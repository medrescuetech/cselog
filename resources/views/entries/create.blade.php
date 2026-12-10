@extends('layouts.app')
@section('title', 'Log high risk work')
@push('head')
@include('partials.map-assets')
@endpush

@section('content')
<form method="post" action="{{ route('entries.store') }}" class="max-w-xl mx-auto space-y-5" x-data="logForm(@js($workTypes->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'is_other' => $t->is_other, 'requires_note' => $t->requires_note, 'notes_prompt' => $t->notes_prompt])->values()), @js(['workTypeId' => (int) old('work_type_id', $defaultType?->id ?? 0)]))">
  @csrf
  <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
  <div class="flex items-baseline justify-between">
    <h1 class="text-2xl font-bold">Log high risk work</h1>
    <div class="text-right">
      <div class="font-mono text-2xl text-slate-300"><span x-text="clock"></span></div>
      <div class="text-[11px] text-slate-500">Australia/Perth</div>
    </div>
  </div>

  @if ($errors->any())
    <div class="bg-red-900/60 border border-red-700 rounded-lg p-3 text-sm">
      @foreach ($errors->all() as $e) <div>{{ $e }}</div> @endforeach
    </div>
  @endif

  <div class="grid gap-2 md:grid-cols-2">
    <label class="flex items-center gap-3 rounded-lg border px-3 py-3 text-sm font-semibold"
           :class="planned ? 'bg-amber-700 border-amber-500' : 'bg-slate-800 border-slate-700'">
      <input type="checkbox" x-model="planned" @change="if (planned) late = false" class="h-5 w-5">
      Schedule in advance
    </label>
    <label class="flex items-center gap-3 rounded-lg border px-3 py-3 text-sm font-semibold"
           :class="late ? 'bg-amber-700 border-amber-500' : 'bg-slate-800 border-slate-700'">
      <input type="checkbox" x-model="late" @change="if (late) planned = false" class="h-5 w-5">
      Log a late start
    </label>
  </div>

  <div x-show="planned" x-cloak class="bg-amber-950/35 border border-amber-800 rounded-lg p-3 space-y-2">
    <label class="block text-sm text-slate-300">Planned start — Australia/Perth
      <input type="datetime-local" name="planned_start_at" x-model="plannedStart" :disabled="!planned" required
             class="mt-1 w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2"></label>
    <p class="text-xs text-slate-500">This job will be created as Pending, appear in the Pending list immediately, and appear on the Open Board on its planned Perth calendar day. Press Start when work actually begins.</p>
  </div>

  <div x-show="late" x-cloak class="bg-slate-800 rounded-lg p-3 space-y-2">
    <label class="block text-sm text-slate-300">Logged late — actual start time (Australia/Perth)
      <input type="datetime-local" name="opened_at" x-model="openedAt" :disabled="!late" class="mt-1 w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2"></label>
    <input name="late_reason" placeholder="Reason (e.g. radio traffic)" class="w-full rounded-lg bg-slate-900 border border-slate-700 px-3 py-2">
  </div>

  <label class="block"><span class="text-sm text-slate-300">High risk work type</span>
    <select name="work_type_id" x-model.number="workTypeId" class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3 text-lg">
      @foreach ($workTypes as $t)
        <option value="{{ $t->id }}" @selected(old('work_type_id', $defaultType?->id) == $t->id)>{{ $t->name }}</option>
      @endforeach
    </select></label>

  <label class="block" x-show="selectedType()?.is_other" x-cloak>
    <span class="text-sm text-slate-300">Describe the high risk work</span>
    <input name="other_description" value="{{ old('other_description') }}" :required="selectedType()?.is_other"
           class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3"
           placeholder="e.g. pressure testing / lifting operation">
  </label>

  @if ($workTags->isNotEmpty())
    <fieldset class="rounded-lg border border-slate-700 bg-slate-800/70 p-3">
      <legend class="px-2 text-sm text-slate-300">Additional activities / hazards (optional)</legend>
      <div class="flex flex-wrap gap-3">@foreach ($workTags as $tag)
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="work_tags[]" value="{{ $tag->id }}" @checked(in_array($tag->id, old('work_tags', [])))> {{ $tag->name }}</label>
      @endforeach</div>
    </fieldset>
  @endif

  {{-- Location picker --}}
  <div>
    <span class="text-sm text-slate-300">Location</span>
    <input type="hidden" name="location_id" :value="picked?.id || ''">
    <input type="hidden" name="location_label" :value="picked ? '' : adhoc.label">
    <input type="hidden" name="easting" :value="picked ? '' : adhoc.e">
    <input type="hidden" name="northing" :value="picked ? '' : adhoc.n">

    <template x-if="picked || adhoc.e">
      <div class="mt-1 flex items-center gap-3 rounded-lg bg-emerald-900/50 border border-emerald-700 px-3 py-3">
        <div class="flex-1">
          <div class="font-semibold text-lg" x-text="picked ? picked.name : adhoc.label"></div>
          <div class="text-xs text-slate-300" x-text="picked ? (picked.area || '') : (adhoc.area ? adhoc.area + ' · ' : '') + 'ad-hoc pin, not saved to catalogue'"></div>
        </div>
        <button type="button" @click="picked = null; adhoc = {}" class="text-slate-300 hover:text-white px-2 py-2">change</button>
      </div>
    </template>

    <div x-show="!picked && !adhoc.e" class="mt-1 space-y-2">
      <input type="search" x-model="q" @input.debounce.200ms="search()" placeholder="Search locations…" autocomplete="off"
             class="w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3 text-lg">
      <div class="text-xs text-slate-500 px-1" x-text="q ? 'Matches' : 'Recent'"></div>
      <div class="grid gap-1">
        <template x-for="l in results" :key="l.id">
          <button type="button" @click="picked = l" class="text-left rounded-lg bg-slate-800 hover:bg-slate-700 px-3 py-3 flex items-center gap-2">
            <span class="flex-1"><span class="font-medium" x-text="l.name"></span>
              <span class="text-xs text-slate-400 ml-2" x-text="l.area || ''"></span></span>
          </button>
        </template>
        <div x-show="q && !results.length" class="text-slate-400 text-sm px-1">No match — drop a pin below.</div>
      </div>
      <button type="button" @click="openPin()" class="w-full rounded-lg border-2 border-dashed border-slate-600 hover:border-slate-400 px-3 py-3 text-lg">＋ New location (drop a pin)</button>
    </div>
  </div>

  <label class="block"><span class="text-sm text-slate-300">Notes <span x-show="selectedType()?.requires_note" class="text-amber-400">(required)</span></span>
    <textarea name="notes" rows="3" :required="selectedType()?.requires_note"
              :placeholder="selectedType()?.notes_prompt || 'High risk work notes…'"
              class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3">{{ old('notes') }}</textarea>
    <div class="mt-1 text-xs text-slate-500" x-show="selectedType()?.notes_prompt" x-text="selectedType()?.notes_prompt"></div>
  </label>
  <div class="grid grid-cols-2 gap-3">
    <label class="block"><span class="text-sm text-slate-300">Permit no.</span>
      <input name="permit_no" value="{{ old('permit_no') }}" class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3"></label>
    <label class="block"><span class="text-sm text-slate-300">Reported by</span>
      <input name="reported_by" value="{{ old('reported_by') }}" placeholder="Ch.2 – Dave" class="mt-1 w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3"></label>
  </div>

  <button :disabled="!picked && !adhoc.e" class="w-full rounded-xl bg-red-600 hover:bg-red-500 disabled:opacity-40 py-4 text-xl font-bold">SUBMIT HIGH RISK WORK</button>

  {{-- S2: pin drop --}}
  <div x-show="pinOpen" x-cloak class="fixed inset-0 z-50 bg-slate-950 flex flex-col">
    <div class="flex items-center gap-3 p-3 bg-slate-900 border-b border-slate-800">
      <div class="flex-1 font-semibold">Tap the map to place the pin, drag to adjust</div>
      <label class="flex items-center gap-2 text-xs text-slate-400 whitespace-nowrap">Pin size
        <input type="range" min="12" max="48" x-model.number="pinSize" @input="if (marker) marker.setIcon(pinIcon())" class="w-24">
      </label>
      <div class="font-mono text-xs text-slate-400" x-text="pin.e ? `E ${pin.e.toFixed(1)} N ${pin.n.toFixed(1)}` : ''"></div>
      <button type="button" @click="pinOpen = false" class="px-3 py-2 rounded bg-slate-800">Cancel</button>
    </div>
    <div id="pinmap" class="flex-1"></div>
    <div x-show="pin.e" class="p-3 bg-slate-900 border-t border-slate-800 space-y-3">
      <div x-show="pin.nearby.length" class="rounded-lg bg-amber-900/50 border border-amber-700 p-3 text-sm">
        This is close to <template x-for="nb in pin.nearby.slice(0,2)"><span>
          <button type="button" @click="usePin(nb)" class="underline font-semibold" x-text="nb.name"></button>
          <span class="text-slate-300" x-text="`(${nb.distance_m} m) `"></span></span></template>
        — use that instead?
      </div>
      <div class="text-sm text-slate-300">Area: <span class="font-medium" x-text="pin.area || '—'"></span></div>
      <div class="font-semibold">Save this location for next time?</div>
      <input x-model="pin.name" placeholder="Name, e.g. Sump 4 – north wall" class="w-full rounded-lg bg-slate-800 border border-slate-700 px-3 py-3 text-lg">
      <p class="text-red-400 text-sm" x-show="pin.error" x-text="pin.error"></p>
      <div class="grid grid-cols-2 gap-3">
        <button type="button" @click="adhocPin()" class="rounded-lg bg-slate-700 hover:bg-slate-600 py-3">No, just this once</button>
        <button type="button" @click="savePin()" :disabled="!pin.name" class="rounded-lg bg-emerald-600 hover:bg-emerald-500 disabled:opacity-40 py-3 font-semibold">Yes, save</button>
      </div>
    </div>
  </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('js/hwrt-log-form.js') }}?v={{ filemtime(public_path('js/hwrt-log-form.js')) }}"></script>
@endpush
