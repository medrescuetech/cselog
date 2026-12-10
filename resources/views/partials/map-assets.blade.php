{{-- Leaflet + HWRT map runtime, in load order. Versioned by mtime so browsers never mix old and new map code. --}}
<link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
<script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
<script>window.HwrtPoiTypes = @json(\App\Models\Landmark::POI_TYPES);</script>
@foreach (['hwrt-geo', 'hwrt-map-util', 'hwrt-map-vectors', 'hwrt-map-markers', 'hwrt-map', ...($extra ?? [])] as $script)
<script src="{{ asset("js/{$script}.js") }}?v={{ filemtime(public_path("js/{$script}.js")) }}"></script>
@endforeach
