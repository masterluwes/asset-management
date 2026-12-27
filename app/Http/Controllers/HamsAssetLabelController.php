<?php

namespace App\Http\Controllers;

use App\Helpers\HamsTime;
use App\Http\Traits\ResolvesHamsProperty;
use Com\Tecnick\Barcode\Barcode;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Print labels: one sheet per floor, room or choice of assets. Each label has the asset's name, room, tag and a QR code
 * that opens the asset's page. A label counts as printed once "Print" is pressed on its sheet.
 */
class HamsAssetLabelController extends Controller
{
    use ResolvesHamsProperty;

    /** Labels on one page; a longer sheet is split so the browser can still print it. */
    private const PER_PAGE = 480;

    /** Roll labels that label printers commonly use, width x height in mm; any other size can be typed in. */
    private const ROLL_SIZES = ['40x30', '50x25', '50x30', '60x40', '62x29', '100x50'];

    public function index(Request $request): View
    {
        $property = $this->managedProperty();
        $chosen = array_filter((array) $request->query('rooms', []), 'is_numeric');

        return view('hams.assets.labels', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'size' => $this->labelSize($property),
            'rollSizes' => self::ROLL_SIZES,
            'floors' => $this->labels($property)->groupBy('floor.id', 'floor.name', 'floor.hams_sort_order')
                ->orderBy('floor.hams_sort_order')->orderBy('floor.name')
                ->selectRaw('COUNT(*) as labels, COUNT(DISTINCT '.DB::getTablePrefix().'room.id) as rooms')
                ->selectRaw('COUNT('.DB::getTablePrefix().'assets.hams_label_printed_at) as printed, MAX('.DB::getTablePrefix().'assets.hams_label_printed_at) as printed_at')
                ->addSelect(['floor.id', 'floor.name'])->get(),
            // Coming from "Register in several rooms": the labels of those rooms first.
            'registered' => max(0, $request->integer('registered')),
            'chosen' => $chosen,
            'chosenCount' => $chosen ? $this->labels($property)->whereIn('room.id', $chosen)->whereNull('assets.hams_label_printed_at')->count() : 0,
        ]);
    }

    public function print(Request $request): View
    {
        $property = $this->managedProperty();
        if ($request->boolean('test')) {
            $sample = (object) ['id' => null, 'name' => trans('hams/labels.test_name'), 'type' => null, 'model' => null, 'room' => '101', 'asset_tag' => 'TEST-0001'];

            return $this->sheet($property, new LengthAwarePaginator([$sample], 1, 1));
        }
        $pick = fn (string $key) => array_map('intval', array_filter((array) $request->query($key, []), 'is_numeric'));
        [$ids, $rooms, $floor] = [$pick('ids'), $pick('rooms'), $request->integer('floor')];
        abort_unless($ids || $rooms || $floor, 404);
        $this->logOtherPropertyLocation($property, $floor);
        array_map(fn (int $room) => $this->logOtherPropertyLocation($property, $room), $rooms);

        $labels = $this->labels($property, $ids !== [])
            ->when($ids, fn (Builder $query) => $query->whereIn('assets.id', $ids))
            ->when($rooms, fn (Builder $query) => $query->whereIn('room.id', $rooms))
            ->when($floor, fn (Builder $query) => $query->where('floor.id', $floor))
            ->when($request->boolean('new'), fn (Builder $query) => $query->whereNull('assets.hams_label_printed_at'))
            ->orderBy('floor.hams_sort_order')->orderBy('floor.name')->orderByRaw('LENGTH(room.hams_room_key)')->orderBy('room.hams_room_key')
            ->orderBy('categories.name')->orderByRaw('LENGTH(assets.asset_tag)')->orderBy('assets.asset_tag')
            ->select(['assets.id', 'assets.asset_tag', 'assets.name', 'categories.name as type', 'models.name as model', 'room.hams_room_number as room'])
            ->paginate(self::PER_PAGE)->withQueryString();
        abort_if($labels->isEmpty(), 404);

        return $this->sheet($property, $labels);
    }

    private function sheet(int $property, LengthAwarePaginator $labels): View
    {
        return view('hams.assets.labels-print', [
            'property' => DB::table('companies')->where('id', $property)->first(['name', 'property_code']),
            'labels' => $labels,
            'roll' => $this->rollLabel($this->labelSize($property)),
            'qr' => fn (?int $asset) => $this->qr($asset),
        ]);
    }

    /** What the property prints on: A4 sticker sheets, or the roll label in its label printer. */
    public function size(Request $request): RedirectResponse
    {
        $property = $this->managedProperty();
        $data = $request->validate([
            'size' => ['required', Rule::in(['a4', ...self::ROLL_SIZES, 'other'])],
            'width' => ['nullable', 'required_if:size,other', 'integer', 'between:30,110'],
            'height' => ['nullable', 'required_if:size,other', 'integer', 'between:15,110'],
        ]);
        DB::table('companies')->where('id', $property)
            ->update(['hams_label_size' => $data['size'] === 'other' ? $data['width'].'x'.$data['height'] : $data['size']]);

        return to_route('hams.assets.labels')->with('success', trans('hams/labels.size_saved'));
    }

    private function labelSize(int $property): string
    {
        return (string) DB::table('companies')->where('id', $property)->value('hams_label_size');
    }

    /**
     * Where things go on one roll label, in mm and points; null for A4 sheets. The QR code sits left of the text, or
     * above it on a label that is about as tall as it is wide.
     *
     * @return array{width: int, height: int, qr: float, stacked: bool, font: float}|null
     */
    private function rollLabel(string $size): ?array
    {
        if (! preg_match('/^(\d+)x(\d+)$/', $size, $found)) {
            return null;
        }
        [$width, $height] = [(int) $found[1], (int) $found[2]];
        $stacked = $height >= $width * 0.9;

        return [
            'width' => $width, 'height' => $height, 'stacked' => $stacked,
            'qr' => round($stacked ? min($height * 0.48, $width - 4) : min($height - 4, $width * 0.42), 1),
            'font' => round(min(14, max(6, $height * 0.3)), 1),
        ];
    }

    /** "Print" was pressed: remembers the date on the property's own assets of that sheet. */
    public function printed(Request $request): Response
    {
        $property = $this->managedProperty();
        $data = $request->validate(['ids' => ['required', 'array', 'max:'.self::PER_PAGE], 'ids.*' => ['integer']]);
        DB::table('assets')->where('company_id', $property)->whereIn('id', $data['ids'])->update(['hams_label_printed_at' => now()]);

        return response()->noContent();
    }

    /** The day a floor's labels were last printed, in words. */
    public static function printedOn(string $printedAt): string
    {
        $day = HamsTime::date($printedAt);

        return $day === HamsTime::date(now()) ? trans('hams/labels.printed_today') : trans('hams/labels.printed_on', ['date' => $day]);
    }

    /** The property's assets that can carry a label: placed in a room (or not, when chosen one by one) and not retired. */
    private function labels(int $property, bool $unplacedToo = false): Builder
    {
        return DB::table('assets')->where('assets.company_id', $property)->whereNull('assets.deleted_at')
            ->leftJoin('status_labels', 'status_labels.id', '=', 'assets.status_id')
            ->where(fn (Builder $query) => $query->whereNull('status_labels.archived')->orWhere('status_labels.archived', 0))
            ->leftJoin('locations as room', fn ($join) => $join->on('room.id', '=', 'assets.location_id')
                ->where('room.company_id', $property)->where('room.hams_type', 'room'))
            ->leftJoin('locations as floor', 'floor.id', '=', 'room.parent_id')
            ->leftJoin('models', 'models.id', '=', 'assets.model_id')->leftJoin('categories', 'categories.id', '=', 'models.category_id')
            ->when(! $unplacedToo, fn (Builder $query) => $query->whereNotNull('room.id'));
    }

    /** The QR code as SVG, sharp at any print size. It holds the same address as the asset page's own QR code. */
    private function qr(?int $asset): string
    {
        $svg = (new Barcode)->getBarcodeObj('QRCODE,M', $asset ? route('hardware.show', $asset) : route('hams.assets.labels'), -3, -3, 'black')->getSvgCode();

        return substr($svg, (int) strpos($svg, '<svg'));
    }
}
