/* Alpine component for the Log work form (resources/views/entries/create.blade.php).
 * `defaults` carries the server-side values the form starts with. */
function logForm(types, defaults = {}) {
  return {
    types,
    workTypeId: Number(defaults.workTypeId) || 0,
    selectedType() { return this.types.find(t => Number(t.id) === Number(this.workTypeId)) || null; },
    clock: '', late: false, planned: false, openedAt: '', plannedStart: '',
    q: '', results: [], picked: null, adhoc: {},
    pinOpen: false, pin: { e: null, n: null, name: '', area: null, nearby: [], error: '' }, mapObj: null, marker: null, pinSize: 20,
    init() {
      const fmtPerth = new Intl.DateTimeFormat('en-AU', { timeZone: 'Australia/Perth', hour: '2-digit', minute: '2-digit', hour12: false });
      const perthLocalValue = d => {
        const parts = new Intl.DateTimeFormat('en-CA', {
          timeZone: 'Australia/Perth', year: 'numeric', month: '2-digit', day: '2-digit',
          hour: '2-digit', minute: '2-digit', hour12: false
        }).formatToParts(d).reduce((a, p) => (a[p.type] = p.value, a), {});
        return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
      };
      const tick = () => {
        const d = new Date();
        this.clock = fmtPerth.format(d);
        if (!this.late) this.openedAt = perthLocalValue(d);
      };
      tick(); setInterval(tick, 1000);
      this.search();
    },
    async search() { this.results = await fetch('/api/locations?q=' + encodeURIComponent(this.q)).then(r => r.json()); },
    async openPin() {
      this.pinOpen = true; this.pin = { e: null, n: null, name: this.q, area: null, nearby: [], error: '' };
      await this.$nextTick();
      if (!this.mapObj) {
        this.mapObj = await HwrtMap.create('pinmap', { skipPrints: true, leaflet: { maxZoom: 8 } });
        this.mapObj.map.on('click', ev => this.place(this.mapObj.fromLL(ev.latlng)));
      } else { this.mapObj.map.invalidateSize(); }
      if (this.marker) { this.marker.remove(); this.marker = null; }
    },
    pinIcon() {
      const w = this.pinSize, h = Math.round(w * 1.4);
      return L.divIcon({
        className: 'hwrt-pin',
        iconSize: [w, h],
        iconAnchor: [w / 2, h - 2],
        html: `<svg width="${w}" height="${h}" viewBox="0 0 30 42"><path d="M15 41 C15 41 2 24 2 15 A13 13 0 0 1 28 15 C28 24 15 41 15 41Z" fill="#ef4444" stroke="#fff" stroke-width="3"/><circle cx="15" cy="15" r="5" fill="#fff"/></svg>`,
      });
    },
    async place({ e, n }) {
      this.pin.e = e; this.pin.n = n;
      const ll = this.mapObj.toLL(e, n);
      if (this.mapObj.map.getZoom() < 2) this.mapObj.map.setView(ll, 2);
      if (!this.marker) {
        this.marker = L.marker(ll, { draggable: true, icon: this.pinIcon() }).addTo(this.mapObj.map);
        this.marker.on('dragend', () => this.place(this.mapObj.fromLL(this.marker.getLatLng())));
      } else this.marker.setLatLng(ll);
      const r = await fetch(`/api/locations/nearby?easting=${e}&northing=${n}`).then(r => r.json());
      this.pin.area = r.area?.name || null; this.pin.nearby = r.nearby;
    },
    usePin(nb) { this.picked = { id: nb.id, name: nb.name, area: this.pin.area }; this.pinOpen = false; },
    adhocPin() {
      this.adhoc = { label: this.pin.name || `Pin E${Math.round(this.pin.e)} N${Math.round(this.pin.n)}`, e: this.pin.e, n: this.pin.n, area: this.pin.area };
      this.pinOpen = false;
    },
    async savePin() {
      this.pin.error = '';
      const r = await fetch('/api/locations', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrf, Accept: 'application/json' },
        body: JSON.stringify({ name: this.pin.name, easting: this.pin.e, northing: this.pin.n }) });
      const j = await r.json();
      if (!r.ok) { this.pin.error = j.message || 'Could not save'; return; }
      this.picked = { id: j.id, name: j.name, area: j.area?.name }; this.pinOpen = false;
    },
  };
}
