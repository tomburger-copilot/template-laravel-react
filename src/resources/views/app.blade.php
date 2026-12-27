<!DOCTYPE html>
<html lang="en">
  <head>
    <meta charset="UTF-8" />
    <link rel="icon" type="image/svg+xml" href="/vite.svg" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="app-name" content="{{ config('app.name') }}" />
    <meta name="csrf-token" content="{{ csrf_token() }}" />
    <meta name="social-providers" content="{{ json_encode(array_values(array_filter(['google', 'microsoft', 'seznam'], fn ($provider) => filled(config('services.' . $provider . '.client_id')) && filled(config('services.' . $provider . '.client_secret')))), JSON_THROW_ON_ERROR) }}" />
    <meta name="terminology" content="{{ json_encode(config('terminology'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) }}" />
    <title>{{ config('app.name') }}</title>
    <!-- Scripts -->
    @viteReactRefresh
    @vite(['frontend/main.tsx'])
  </head>
  <body>
    <div id="root"></div>
  </body>
</html>
