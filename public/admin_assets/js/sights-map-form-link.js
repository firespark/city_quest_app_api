(() => {
    const link = document.querySelector('[data-sight-map-link]');
    if (!link?.dataset.sightId) return;
    const key = `quest-admin:sight-coordinates:${link.dataset.userId}`;
    const form = link.closest('form');

    function applySaved(message) {
        if (!Array.isArray(message?.sights)) return;
        const sight = message.sights.find((row) => String(row.id) === link.dataset.sightId);
        if (!sight || [sight.latitude, sight.longitude].some((value) => value === null || String(value).trim() === '')) return;
        const lat = Number(sight.latitude);
        const lng = Number(sight.longitude);
        if (!Number.isFinite(lat) || !Number.isFinite(lng) || Math.abs(lat) > 90 || Math.abs(lng) > 180) return;
        for (const name of ['latitude', 'longitude']) {
            form.elements[name].value = sight[name];
            form.elements[name].dispatchEvent(new Event('change', { bubbles: true }));
        }
        link.querySelector('[data-map-saved]').hidden = false;
    }

    try {
        if ('BroadcastChannel' in window) {
            const channel = new BroadcastChannel(key);
            channel.onmessage = (event) => applySaved(event.data);
        }
    } catch { /* Fall back to storage events when channels are unavailable. */ }
    window.addEventListener('storage', (event) => {
        if (event.key !== key || !event.newValue) return;
        try { applySaved(JSON.parse(event.newValue)); } catch { /* Ignore unrelated storage data. */ }
    });
})();
