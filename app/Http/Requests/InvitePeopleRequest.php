<?php

namespace App\Http\Requests;

use App\Rules\RealEmail;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;

/**
 * Invite form with one row per person (TI2-175). Each row is checked on its own: a problem in a row holds
 * back only that row, so the other rows are still invited. A problem outside the rows, such as too many
 * rows or a permission that is not on the list, stops the whole batch as usual.
 */
abstract class InvitePeopleRequest extends Request
{
    /** Most people one batch may invite. */
    public const MAX_PEOPLE = 20;

    /** Fields of one person, also accepted without rows when a single person is posted. */
    protected const PERSON_FIELDS = ['first_name', 'last_name', 'email', 'role', 'company_id', 'department_id'];

    private ?MessageBag $rowErrors = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'people' => ['required', 'array', 'min:1', 'max:'.self::MAX_PEOPLE],
            'people.*' => ['array'],
            // Accounts are never deleted, so this also covers revoked accounts. HAMS usernames are emails.
            // The email must reach a real person (TI2-174); bail keeps the DNS lookup off an address that already failed.
            'people.*.email' => ['bail', 'required', 'email', 'max:191', 'unique:users,email', 'unique:users,username', app(RealEmail::class)],
        ] + $this->rules;
    }

    /**
     * Problems of the rows that are held back, keyed "people.{row}.{field}". Empty when every row passed.
     */
    public function rowErrors(): MessageBag
    {
        return $this->rowErrors ?? new MessageBag;
    }

    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();

        $people = $this->has('people') ? $this->input('people') : [$this->only(static::PERSON_FIELDS)];
        if (is_array($people)) {
            // SQLite compares text case by case, so STAFF@ and staff@ would both pass the unique check.
            $people = array_map(fn ($person) => is_array($person) && is_string($person['email'] ?? null)
                ? ['email' => Str::lower(trim($person['email']))] + $person
                : $person, $people);
        }
        $this->merge(['people' => $people]);
    }

    /**
     * The same email twice in one batch: the first row keeps it, every later row is held back.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $firstPosition = [];
            foreach (array_values((array) $this->input('people')) as $position => $person) {
                $email = is_array($person) && is_string($person['email'] ?? null) ? $person['email'] : '';
                if ($email === '') {
                    continue;
                }
                if (isset($firstPosition[$email])) {
                    $row = array_keys((array) $this->input('people'))[$position];
                    $validator->errors()->add("people.$row.email", trans('hams.email_twice', ['row' => $firstPosition[$email]]));

                    continue;
                }
                $firstPosition[$email] = $position + 1;
            }
        });
    }

    protected function failedValidation(Validator $validator): void
    {
        $onlyRows = collect($validator->errors()->keys())->every(fn (string $key) => preg_match('/^people\.\d+(\.|$)/', $key) === 1);
        if (! $onlyRows) {
            parent::failedValidation($validator);
        }
        // The controller invites the other rows and sends these problems back with their rows.
        $this->rowErrors = $validator->errors();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'people.*.first_name' => trans('hams.first_name'),
            'people.*.last_name' => trans('hams.last_name'),
            'people.*.email' => trans('hams.email'),
            'people.*.role' => trans('hams.role'),
            'people.*.company_id' => trans('hams.property'),
            'people.*.department_id' => trans('hams.department'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'people.*.email.unique' => trans('hams.email_taken'),
            'people.max' => trans('hams.too_many_people', ['max' => self::MAX_PEOPLE]),
            'people.*.department_id.*' => trans('hams.department_not_in_property'),
        ];
    }
}
