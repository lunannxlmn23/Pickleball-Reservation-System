document.querySelectorAll('[data-facility-barangays]').forEach((form) => {
    const select = form.elements.barangay_id;
    const status = form.querySelector('[data-barangay-status]');
    const retry = form.querySelector('[data-barangay-retry]');

    const loadOptions = async (restoreFocus = false) => {
        retry.disabled = true;
        status.textContent = 'Loading Sogod barangays…';
        status.hidden = false;
        try {
            const response = await fetch(form.dataset.facilityBarangays, { headers: { Accept: 'application/json' } });
            const data = await response.json();
            if (!response.ok || !data.success || !Array.isArray(data.barangays) || !data.barangays.length) {
                throw new Error('Barangay list unavailable');
            }

            const current = select.selectedOptions[0];
            const options = data.barangays.map(({ barangay_id, barangay_name }) =>
                new Option(barangay_name, String(barangay_id))
            );
            if (current && !options.some(({ value }) => value === current.value)) options.unshift(current);
            select.replaceChildren(...options);
            if (current) select.value = current.value;
            status.hidden = true;
            retry.hidden = true;
            if (restoreFocus) select.focus();
        } catch {
            status.textContent = 'Sogod barangays could not be loaded. Retry to change the selected barangay.';
            retry.hidden = false;
        } finally {
            retry.disabled = false;
        }
    };

    retry.addEventListener('click', () => loadOptions(true));
    loadOptions();
});
