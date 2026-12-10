/* Alpine component for Settings → Map overlays (resources/views/settings/landmarks.blade.php).
 * `defaults` carries the form's starting values (old input after a validation error). */
function landmarkSettings(defaults = {}) {
  return {
    mode: 'marker',
    e: '', n: '', markerType: defaults.markerType ?? 'landmark', category: defaults.category ?? 'Landmarks',
    mapObj: null, marker: null,
    vertices: [], sectorLayer: null, cursorLayer: null, cursorPoint: null,
    sectorGeometry: '', sectorColour: defaults.sectorColour ?? '#38bdf8', sectorOpacity: defaults.sectorOpacity ?? 0.08,
    sectorDrawing: false, sectorFinished: false, sectorStatus: '',
    clickTimer: null, pendingSectorPoint: null,
    snapToRoads: true, snapTolerance: 8,
    async init() {
      this.mapObj = await HwrtMap.create('landmark-map', { skipPrints: true, collapsed: true });
      this.mapObj.map.on('click', event => this.mode === 'sector' ? this.queueSectorClick(event.latlng) : this.setPoint(event.latlng));
      this.mapObj.map.on('mousemove', event => this.updateCursor(event.latlng));
      this.mapObj.map.on('dblclick', event => {
        if (this.mode !== 'sector') return;
        event.originalEvent.preventDefault();
        this.finishSector(false);
      });
    },
    setPoint(latlng) {
      const p = this.mapObj.fromLL(latlng);
      this.e = p.e.toFixed(3);
      this.n = p.n.toFixed(3);
      if (!this.marker) this.marker = L.marker(latlng).addTo(this.mapObj.map);
      else this.marker.setLatLng(latlng);
    },
    startMarkerMode() {
      this.mode = 'marker';
      this.sectorDrawing = false;
      this.sectorStatus = '';
      this.clearPendingClick(false);
      this.mapObj?.map?.doubleClickZoom?.enable();
      this.setMapCursor();
      this.redrawCursor();
    },
    startSectorMode() {
      this.mode = 'sector';
      this.sectorDrawing = !this.sectorFinished;
      this.sectorStatus = this.sectorFinished
        ? 'Sector is closed. Use Undo to continue editing or Add sector to save.'
        : 'Click along the boundary line, then use Finish.';
      this.mapObj?.map?.doubleClickZoom?.disable();
      this.setMapCursor();
      this.redrawSector();
    },
    queueSectorClick(latlng) {
      if (!this.sectorDrawing) return;
      this.clearPendingClick(false);
      this.pendingSectorPoint = latlng;
      this.clickTimer = setTimeout(() => {
        const point = this.pendingSectorPoint;
        this.pendingSectorPoint = null;
        this.clickTimer = null;
        this.addVertex(point);
      }, 350);
    },
    clearPendingClick(commit) {
      if (this.clickTimer) clearTimeout(this.clickTimer);
      const point = this.pendingSectorPoint;
      this.clickTimer = null;
      this.pendingSectorPoint = null;
      if (commit && point) this.addVertex(point);
    },
    updateCursor(latlng) {
      if (this.mode !== 'sector' || !this.sectorDrawing) return;
      const snapped = this.snapPoint(latlng);
      this.cursorPoint = snapped.latlng;
      this.sectorStatus = snapped.snapped
        ? `Snapped to road linework. Vertices: ${this.vertices.length}`
        : `Drawing boundary line. Vertices: ${this.vertices.length}`;
      this.redrawCursor();
    },
    addVertex(latlng) {
      if (!latlng || !this.sectorDrawing) return;
      const snapped = this.snapPoint(latlng);
      const p = this.mapObj.fromLL(snapped.latlng);
      this.vertices.push([Number(p.e.toFixed(3)), Number(p.n.toFixed(3))]);
      this.sectorFinished = false;
      this.sectorGeometry = '';
      this.sectorStatus = `${this.vertices.length} point${this.vertices.length === 1 ? '' : 's'} added.`;
      this.redrawSector();
    },
    undoVertex() {
      this.clearPendingClick(false);
      if (this.sectorFinished) {
        this.sectorFinished = false;
        this.sectorDrawing = true;
        this.sectorGeometry = '';
        this.mapObj?.map?.doubleClickZoom?.disable();
      }
      this.vertices.pop();
      this.sectorStatus = this.vertices.length ? 'Removed the last point.' : 'Boundary cleared.';
      this.setMapCursor();
      this.redrawSector();
    },
    clearVertices() {
      this.clearPendingClick(false);
      this.vertices = [];
      this.cursorPoint = null;
      this.sectorFinished = false;
      this.sectorDrawing = this.mode === 'sector';
      this.sectorGeometry = '';
      this.sectorStatus = 'Boundary cleared. Click along the sector line to restart.';
      if (this.sectorDrawing) this.mapObj?.map?.doubleClickZoom?.disable();
      this.setMapCursor();
      this.redrawSector();
    },
    finishSector(commitPending = true) {
      if (this.mode !== 'sector') return;
      this.clearPendingClick(commitPending);
      if (this.vertices.length < 3) {
        this.sectorStatus = 'Add at least three boundary points before finishing.';
        return;
      }
      this.sectorDrawing = false;
      this.sectorFinished = true;
      this.cursorPoint = null;
      this.sectorGeometry = JSON.stringify({ type: 'Polygon', coordinates: [[...this.vertices, this.vertices[0]]] });
      this.sectorStatus = 'Sector closed. Review it, then Add sector or Undo to continue editing.';
      this.mapObj?.map?.doubleClickZoom?.enable();
      this.setMapCursor();
      this.redrawSector();
      this.redrawCursor();
    },
    cancelSector() {
      this.clearPendingClick(false);
      this.vertices = [];
      this.cursorPoint = null;
      this.sectorGeometry = '';
      this.sectorDrawing = false;
      this.sectorFinished = false;
      this.startMarkerMode();
      this.redrawSector();
    },
    redrawSector() {
      if (this.sectorLayer) this.sectorLayer.remove();
      this.sectorLayer = null;
      if (!this.vertices.length) {
        this.redrawCursor();
        return;
      }
      this.sectorLayer = L.layerGroup().addTo(this.mapObj.map);
      const points = this.vertices.map(v => this.mapObj.toLL(v[0], v[1]));
      if (this.sectorFinished) {
        L.polygon(points, { color: this.sectorColour, weight: 2, fillOpacity: Number(this.sectorOpacity) }).addTo(this.sectorLayer);
      } else if (points.length > 1) {
        L.polyline(points, { color: this.sectorColour, weight: 3 }).addTo(this.sectorLayer);
      }
      for (const point of points) {
        L.circleMarker(point, { radius: 4, color: '#fff', weight: 1, fillColor: this.sectorColour, fillOpacity: 1 }).addTo(this.sectorLayer);
      }
      this.redrawCursor();
    },
    redrawCursor() {
      if (this.cursorLayer) this.cursorLayer.remove();
      this.cursorLayer = null;
      if (!this.sectorDrawing || !this.cursorPoint) return;
      this.cursorLayer = L.layerGroup().addTo(this.mapObj.map);
      const last = this.vertices.at(-1);
      if (last) {
        L.polyline([this.mapObj.toLL(last[0], last[1]), this.cursorPoint], {
          color: this.sectorColour,
          weight: 2,
          dashArray: '6 6',
        }).addTo(this.cursorLayer);
      }
      L.circleMarker(this.cursorPoint, { radius: 3, color: this.sectorColour, weight: 2, fillOpacity: 0 }).addTo(this.cursorLayer);
    },
    setMapCursor() {
      const container = this.mapObj?.map?.getContainer?.();
      if (container) container.style.cursor = this.sectorDrawing ? 'crosshair' : '';
    },
    snapPoint(latlng) {
      const roads = this.mapObj?.roads;
      if (!this.snapToRoads || !roads || typeof roads.eachLayer !== 'function') {
        return { latlng, snapped: false };
      }
      const p = this.mapObj.fromLL(latlng);
      const tolerance = Number(this.snapTolerance) || 8;
      let best = null;
      roads.eachLayer(layer => {
        const lines = this.latLngLines(layer.getLatLngs ? layer.getLatLngs() : []);
        for (const line of lines) {
          for (let i = 1; i < line.length; i++) {
            const a = this.mapObj.fromLL(line[i - 1]);
            const b = this.mapObj.fromLL(line[i]);
            const candidate = this.closestOnSegment(p, a, b);
            if (candidate.distance <= tolerance && (!best || candidate.distance < best.distance)) {
              best = candidate;
            }
          }
        }
      });
      return best ? { latlng: this.mapObj.toLL(best.e, best.n), snapped: true } : { latlng, snapped: false };
    },
    latLngLines(value) {
      if (!Array.isArray(value)) return [];
      if (value.length && typeof value[0].lat === 'number') return [value];
      return value.flatMap(child => this.latLngLines(child));
    },
    closestOnSegment(p, a, b) {
      const dx = b.e - a.e;
      const dy = b.n - a.n;
      const lengthSquared = (dx * dx) + (dy * dy);
      const t = lengthSquared ? Math.max(0, Math.min(1, (((p.e - a.e) * dx) + ((p.n - a.n) * dy)) / lengthSquared)) : 0;
      const e = a.e + (t * dx);
      const n = a.n + (t * dy);
      return { e, n, distance: Math.hypot(p.e - e, p.n - n) };
    },
  };
}
