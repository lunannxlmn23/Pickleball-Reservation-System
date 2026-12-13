const documentViewer = document.getElementById('application-document-viewer');

if (documentViewer && typeof documentViewer.showModal === 'function') {
    const title = documentViewer.querySelector('#application-document-title');
    const applicant = documentViewer.querySelector('#application-document-applicant');
    const status = documentViewer.querySelector('[data-document-status]');
    const preview = documentViewer.querySelector('[data-document-preview]');
    const retry = documentViewer.querySelector('[data-document-retry]');
    const download = documentViewer.querySelector('[data-document-download]');
    let trigger;
    let pendingRequest;
    let previewUrl;

    const clearPreview = () => {
        pendingRequest?.abort();
        preview.replaceChildren();
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        download.hidden = true;
        download.removeAttribute('href');
        retry.hidden = true;
        documentViewer.removeAttribute('aria-busy');
    };

    const showStatus = (message, canRetry = false) => {
        status.textContent = message;
        status.hidden = false;
        retry.hidden = !canRetry;
    };

    const loadDocument = async () => {
        clearPreview();
        const request = new AbortController();
        pendingRequest = request;
        documentViewer.setAttribute('aria-busy', 'true');
        showStatus('Loading document…');

        try {
            const url = new URL(trigger.href);
            url.searchParams.set('mode', 'preview');
            const response = await fetch(url, { signal: request.signal });
            if (request.signal.aborted) return;
            if (response.status === 401 || response.status === 403) {
                showStatus('This document requires an active Admin session. Sign in again to open it.');
                return;
            }
            if (response.status === 404) {
                showStatus('This document or its submitted file is no longer available.');
                return;
            }
            if (response.headers.get('X-Document-Error') === 'fileinfo-unavailable') {
                showStatus('Document previews require PHP Fileinfo. On localhost, restart with serve.cmd. For hosted sites, contact your administrator.');
                return;
            }
            if (!response.ok) throw new Error('Document unavailable');

            const file = await response.blob();
            if (request.signal.aborted) return;
            if (!['application/pdf', 'image/jpeg', 'image/png'].includes(file.type)) {
                showStatus('This document type cannot be previewed.');
                return;
            }

            previewUrl = URL.createObjectURL(file);
            const media = document.createElement(file.type === 'application/pdf' ? 'iframe' : 'img');
            const label = `${title.textContent} for ${applicant.textContent}`;
            if (media instanceof HTMLImageElement) media.alt = label;
            else media.title = label;
            media.src = previewUrl;
            media.addEventListener('error', () => {
                if (!request.signal.aborted) showStatus('Preview unavailable. Download the file to open it.');
            });
            preview.append(media);
            download.href = trigger.href;
            download.hidden = false;
            status.hidden = true;
        } catch {
            if (!request.signal.aborted) showStatus('The document service is temporarily unavailable. Try again.', true);
        } finally {
            if (!request.signal.aborted) documentViewer.removeAttribute('aria-busy');
        }
    };

    document.querySelectorAll('[data-view-application-document]').forEach((link) => {
        link.addEventListener('click', (event) => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            trigger = link;
            title.textContent = link.dataset.documentLabel;
            applicant.textContent = link.dataset.applicant;
            documentViewer.showModal();
            loadDocument();
        });
    });
    retry.addEventListener('click', loadDocument);
    documentViewer.addEventListener('close', () => {
        clearPreview();
        trigger?.focus({ preventScroll: true });
    });
}
