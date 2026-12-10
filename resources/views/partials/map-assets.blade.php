{{-- Leaflet + HWRT map runtime, in load order. Versioned by mtime so browsers never mix old and new map code. --}}
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
@foreach (['hwrt-geo', 'hwrt-map', ...($extra ?? [])] as $script)
<script src="{{ asset("js/{$script}.js") }}?v={{ filemtime(public_path("js/{$script}.js")) }}"></script>
@endforeach
