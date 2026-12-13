@extends('layouts.app')
@section('title', 'Map')
@section('main-class', 'relative')
@push('head')
@include('partials.map-assets', ['extra' => ['hwrt-draw']])
<style>
  #map { position: absolute; inset: 0; background: #0f172a; }
  .leaflet-container { font: inherit; }
  .leaflet-control-layers { background: #1e293b; color: #e2e8f0; border: 1px solid #334155; }
  .leaflet-control-layers-toggle { filter: invert(1); }
  .leaflet-popup-content-wrapper, .leaflet-popup-tip { background: #1e293b; color: #e2e8f0; }
</style>
@endpush

@section('content')
<div id="map" data-save-view-url="{{ route('settings.map.view') }}" data-poll-seconds="{{ (int) config('hwrt.poll_seconds') }}"></div>

<div id="map-status" class="hidden absolute top-3 left-1/2 -translate-x-1/2 z-[1100] max-w-xl rounded-lg border px-4 py-3 text-sm shadow-xl" role="status" aria-live="polite">
  <span id="map-status-text"></span>
  <button id="map-retry" type="button" class="hidden ml-3 underline font-semibold" onclick="location.reload()">Retry</button>
</div>

<div class="absolute left-3 bottom-3 z-[1000] font-mono text-xs bg-slate-900/90 rounded px-2 py-1" id="coords">E — N —</div>
<div class="absolute right-3 bottom-3 z-[1000] bg-slate-900/90 rounded px-3 py-2 text-xs flex items-center gap-2">
  <label>plan <input id="planop" type="range" min="0" max="1" step="0.05" value="1" class="align-middle w-28"></label>
  <label>pin <input id="pinsize" type="range" min="14" max="42" step="1" value="24" class="align-middle w-20"></label>
  <button id="reset-view" type="button" class="rounded bg-slate-700 hover:bg-slate-600 px-2 py-1">Reset view</button>
  @if (auth()->user()?->atLeast('supervisor'))
    <button id="save-view" type="button" class="rounded bg-sky-700 hover:bg-sky-600 px-2 py-1">Save site view</button>
  @endif
  <span id="count" class="ml-2 font-semibold"></span>
</div>

<button id="addpoi" type="button" class="hidden absolute left-14 top-3 z-[1000] rounded-lg bg-slate-900/90 border border-slate-600 px-3 py-2 text-xs font-semibold hover:bg-slate-800">＋ Point</button>
<button id="hidelayers" type="button" class="absolute right-3 bottom-14 z-[1000] rounded-lg bg-slate-900/90 border border-slate-600 px-3 py-2 text-xs font-semibold hover:bg-slate-800">Hide layers ▴</button>

<div id="poi-form" class="hidden absolute left-3 bottom-72 z-[1100] w-72 rounded-lg border border-slate-600 bg-slate-900/95 p-3 text-sm space-y-2">
  <div class="font-semibold">Add map point</div>
  <label class="block text-xs text-slate-400">Type
    <select id="poi-type" class="mt-1 w-full rounded bg-slate-800 border border-slate-600 px-2 py-1.5"></select>
  </label>
  <label class="block text-xs text-slate-400">Name
    <input id="poi-name" maxlength="120" class="mt-1 w-full rounded bg-slate-800 border border-slate-600 px-2 py-1.5">
  </label>
  <div id="poi-coords" class="font-mono text-[11px] text-slate-400"></div>
  <div id="poi-error" class="hidden text-red-400 text-xs"></div>
  <div class="flex gap-2 pt-1">
    <button id="poi-save" type="button" class="flex-1 rounded bg-emerald-600 hover:bg-emerald-500 px-3 py-2 font-semibold">Save</button>
    <button id="poi-cancel" type="button" class="rounded bg-slate-700 hover:bg-slate-600 px-3 py-2">Cancel</button>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/hwrt-map-page.js') }}?v={{ filemtime(public_path('js/hwrt-map-page.js')) }}"></script>
@endpush
