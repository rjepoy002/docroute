export function initDocumentCamera(acceptPhoto) {
    const dialog = document.querySelector('[data-camera-dialog]');
    const control = name => dialog.querySelector('[data-' + name + ']');
    const video = dialog.querySelector('video');
    const live = control('live-camera');
    const preview = control('captured-photo');
    const status = control('camera-status');
    const captureButton = control('capture');
    const switchButton = control('switch-camera');
    const retakeButton = control('retake');
    const useButton = control('use-photo');
    const nativeInput = document.querySelector('[data-camera-fallback]');
    let stream;
    let reviewBlob;
    let reviewUrl;
    let generation = 0;
    let deviceId;
    let devices = [];
    let nextPage = 1;

    function stopCamera() {
        generation++;
        stream?.getTracks().forEach(track => track.stop());
        stream = undefined;
        video.pause();
        video.srcObject = null;
        live.hidden = captureButton.hidden = switchButton.hidden = true;
    }

    function clearReview() {
        if (reviewUrl) URL.revokeObjectURL(reviewUrl);
        reviewUrl = reviewBlob = undefined;
        preview.removeAttribute('src');
        preview.hidden = retakeButton.hidden = useButton.hidden = true;
    }

    function stop() {
        stopCamera();
        clearReview();
    }

    async function startCamera() {
        stop();
        const attempt = generation;
        status.textContent = 'Opening camera…';
        if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
            status.textContent = 'Live camera requires HTTPS or localhost. Use your device camera or select a photo.';
            return;
        }

        try {
            const requested = await navigator.mediaDevices.getUserMedia({
                video: deviceId ? { deviceId: { exact: deviceId } } : { facingMode: { ideal: 'environment' } },
                audio: false,
            });
            if (attempt !== generation || !dialog.open) {
                requested.getTracks().forEach(track => track.stop());
                return;
            }

            stream = requested;
            video.srcObject = stream;
            await video.play();
            if (attempt !== generation || !dialog.open) return;
            live.hidden = captureButton.hidden = false;
            status.textContent = 'Position the page inside the guide. Keep the text in focus.';
            const activeTrack = stream.getVideoTracks()[0];
            deviceId = activeTrack?.getSettings().deviceId;
            activeTrack?.addEventListener('ended', () => {
                if (attempt !== generation) return;
                stopCamera();
                status.textContent = 'The camera stopped. Open it again or use the device camera or photo library.';
            });
            try {
                const available = await navigator.mediaDevices.enumerateDevices();
                if (attempt !== generation || !dialog.open) return;
                devices = available.filter(device => device.kind === 'videoinput' && device.deviceId);
                switchButton.hidden = devices.length < 2;
            } catch {
                switchButton.hidden = true;
            }
        } catch (error) {
            if (attempt !== generation || !dialog.open) return;
            stopCamera();
            status.textContent = error.name === 'NotAllowedError'
                ? 'Camera permission was denied. Use your device camera or select a photo.'
                : 'The live camera is unavailable. Use your device camera or select a photo.';
        }
    }

    document.querySelector('[data-take-photo]').addEventListener('click', () => {
        deviceId = undefined;
        dialog.showModal();
        startCamera();
    });
    control('close-camera').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', stop);
    window.addEventListener('pagehide', () => {
        stop();
        if (dialog.open) dialog.close();
    });
    control('native-camera').addEventListener('click', () => {
        stop();
        dialog.close();
        nativeInput.click();
    });
    nativeInput.addEventListener('change', () => {
        const photo = nativeInput.files[0];
        if (photo) acceptPhoto(photo);
        nativeInput.value = '';
    });

    switchButton.addEventListener('click', () => {
        const current = devices.findIndex(device => device.deviceId === deviceId);
        deviceId = devices[(current + 1) % devices.length].deviceId;
        startCamera();
    });
    retakeButton.addEventListener('click', startCamera);
    captureButton.addEventListener('click', () => {
        if (!video.videoWidth || !video.videoHeight || captureButton.disabled) return;

        const attempt = generation;
        const canvas = document.createElement('canvas');
        const scale = Math.min(1, 2400 / Math.max(video.videoWidth, video.videoHeight));
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        canvas.getContext('2d').drawImage(video, 0, 0, canvas.width, canvas.height);
        captureButton.disabled = true;
        canvas.toBlob(blob => {
            captureButton.disabled = false;
            if (attempt !== generation || !dialog.open) return;
            if (!blob) {
                status.textContent = 'The photo could not be captured. Try again or use the device camera.';
                return;
            }
            stopCamera();
            reviewBlob = blob;
            reviewUrl = URL.createObjectURL(blob);
            preview.src = reviewUrl;
            preview.hidden = retakeButton.hidden = useButton.hidden = false;
            status.textContent = 'Review the photo before attaching it.';
        }, 'image/jpeg', 0.88);
    });
    useButton.addEventListener('click', () => {
        if (!reviewBlob) return;
        const name = 'Document_Page_' + String(nextPage).padStart(2, '0') + '.jpg';
        if (acceptPhoto(new File([reviewBlob], name, { type: 'image/jpeg' }))) nextPage++;
        dialog.close();
    });
}

