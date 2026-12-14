{{-- Ejay's HAMS workspace (public/hams/index.html), served behind sign-in and locked to the user's role. --}}
<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex,nofollow" />
    <title>HAMS</title>
    <link rel="stylesheet" href="{{ url('css/build/fontawesome.css') }}" />
    <link rel="stylesheet" href="{{ url('hams/workspace.css') }}" />
    <script>
      window.hamsSession = {{ Illuminate\Support\Js::from([
          'role' => $role,
          'name' => auth()->user()->display_name ?: auth()->user()->getFullNameAttribute(),
          'logout' => route('logout.post'),
          'csrf' => csrf_token(),
      ]) }};
    </script>
    <script defer src="{{ url('hams/navigation.js') }}"></script>
    <script defer src="{{ url('hams/inventory-data.js') }}"></script>
    <script defer src="{{ url('hams/sample-inventory.js') }}"></script>
    <script defer src="{{ url('hams/screens.js') }}"></script>
    <script defer src="{{ url('hams/dist/workflows.js') }}"></script>
    <script defer src="{{ url('hams/workspace.js') }}"></script>
  </head>
  <body>
    <a class="skip" href="#main">Skip to content</a>
    <div id="app"></div>
    <dialog id="dialog" aria-labelledby="dialog-title"></dialog>
    <div role="status" id="toast"></div>
    <noscript>Enable JavaScript to open the HAMS workspace.</noscript>
  </body>
</html>
