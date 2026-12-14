/*
 * CampusConnect Phase 35C - QR scanner frontend.
 *
 * Camera frames are decoded locally with jsQR. The decoded payload is sent
 * only in a POST body to this same page for attendance verification. Payloads
 * are never placed in URLs, logged, or written into the DOM.
 */
(function () {
    'use strict';

    var video = document.getElementById('qrVideo');
    var canvas = document.getElementById('qrCanvas');
    var statusEl = document.getElementById('qrStatus');
    var resultEl = document.getElementById('qrResult');
    var detailsEl = document.getElementById('qrDetails');
    var studentEl = document.getElementById('qrStudent');
    var eventEl = document.getElementById('qrEvent');
    var attendanceEl = document.getElementById('qrAttendance');
    var csrfInput = document.getElementById('qrCsrfToken');
    var startBtn = document.getElementById('qrStart');
    var stopBtn = document.getElementById('qrStop');

    if (!video || !canvas || !statusEl || !resultEl || !detailsEl ||
        !studentEl || !eventEl || !attendanceEl || !csrfInput ||
        !startBtn || !stopBtn) {
        return;
    }

    var context = canvas.getContext('2d', { willReadFrequently: true });
    if (!context) {
        return;
    }

    var stream = null;
    var frameId = 0;
    var starting = false;
    var running = false;
    var submitting = false;
    var sessionId = 0;
    var lastDecodeAt = 0;
    var decodeIntervalMs = 100;
    var payloadPattern = /^CC1:[0-9a-f]{64}$/;

    function message(key) {
        return startBtn.getAttribute('data-msg-' + key) || '';
    }

    function setStatus(text, kind) {
        statusEl.textContent = text;
        statusEl.classList.remove('alert-info', 'alert-success', 'alert-warning', 'alert-danger', 'alert-secondary');
        statusEl.classList.add('alert-' + (kind || 'secondary'));
    }

    function setResult(text, kind) {
        resultEl.textContent = text;
        resultEl.classList.remove('text-success', 'text-danger', 'text-muted');
        resultEl.classList.add(kind || 'text-muted');
    }

    function clearDetails() {
        studentEl.textContent = '';
        eventEl.textContent = '';
        attendanceEl.textContent = '';
        detailsEl.classList.add('d-none');
    }

    function showDetails(student, event, status) {
        studentEl.textContent = student;
        eventEl.textContent = event;
        attendanceEl.textContent = status;
        detailsEl.classList.remove('d-none');
    }

    function refreshButtons() {
        startBtn.disabled = starting || running || submitting;
        stopBtn.disabled = !starting && !running;
    }

    function releaseStream() {
        if (stream) {
            stream.getTracks().forEach(function (track) {
                track.stop();
            });
            stream = null;
        }
        video.pause();
        video.srcObject = null;
    }

    function stopCamera(showMessage) {
        sessionId += 1;
        if (frameId) {
            cancelAnimationFrame(frameId);
            frameId = 0;
        }
        lastDecodeAt = 0;
        releaseStream();
        starting = false;
        running = false;
        refreshButtons();
        if (showMessage !== false) {
            setStatus(message('stopped'), 'secondary');
        }
    }

    function errorStatus(error) {
        var name = error && error.name ? error.name : '';
        if (name === 'NotAllowedError' || name === 'SecurityError') {
            setStatus(message('permission'), 'danger');
        } else if (name === 'NotFoundError' || name === 'DevicesNotFoundError') {
            setStatus(message('notfound'), 'danger');
        } else if (name === 'NotReadableError' || name === 'TrackStartError') {
            setStatus(message('readerror'), 'danger');
        } else {
            setStatus(message('error'), 'danger');
        }
    }

    function clearFrame() {
        if (canvas.width > 0 && canvas.height > 0) {
            context.clearRect(0, 0, canvas.width, canvas.height);
        }
    }

    function verify(payload) {
        if (submitting || typeof payload !== 'string') {
            return;
        }

        submitting = true;
        refreshButtons();
        clearDetails();
        setStatus(message('detected'), 'info');

        var formBody = new URLSearchParams();
        formBody.append('csrf_token', csrfInput.value || '');
        formBody.append('qr_payload', payload);
        var bodyText = formBody.toString();
        formBody = null;

        fetch(window.location.pathname, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: bodyText
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('http');
            }
            return response.json();
        }).then(function (data) {
            if (!data || typeof data !== 'object') {
                throw new Error('shape');
            }

            if (typeof data.csrf_token === 'string' && /^[0-9a-f]{64}$/.test(data.csrf_token)) {
                csrfInput.value = data.csrf_token;
            }

            var text = typeof data.message === 'string' ? data.message : '';
            if (data.ok === true) {
                setStatus(text || message('success'), 'success');
                setResult(text || message('success'), 'text-success');
                showDetails(
                    typeof data.student === 'string' ? data.student : '',
                    typeof data.event === 'string' ? data.event : '',
                    typeof data.status === 'string' ? data.status : ''
                );
            } else {
                setStatus(text || message('error'), 'danger');
                setResult(text || message('error'), 'text-danger');
                clearDetails();
            }
        }).catch(function () {
            setStatus(message('network'), 'danger');
            setResult(message('network'), 'text-danger');
            clearDetails();
        }).then(function () {
            // Sensitive values are dropped from JS state after processing.
            bodyText = null;
            payload = null;
            clearFrame();
            submitting = false;
            refreshButtons();
        });
    }

    function scheduleFrame() {
        if (frameId) {
            cancelAnimationFrame(frameId);
            frameId = 0;
        }
        if (running) {
            frameId = requestAnimationFrame(scanFrame);
        }
    }

    function scanFrame() {
        frameId = 0;
        if (!running) {
            return;
        }

        if (video.readyState >= video.HAVE_CURRENT_DATA && video.videoWidth > 0 && video.videoHeight > 0) {
            var now = Date.now();
            if (now - lastDecodeAt >= decodeIntervalMs) {
                lastDecodeAt = now;

                var width = video.videoWidth;
                var height = video.videoHeight;

                // Decode a downscaled frame: at most 640x480, aspect ratio preserved.
                var scale = Math.min(1, 640 / width, 480 / height);
                var decodeWidth = Math.max(1, Math.round(width * scale));
                var decodeHeight = Math.max(1, Math.round(height * scale));

                if (canvas.width !== decodeWidth) {
                    canvas.width = decodeWidth;
                }
                if (canvas.height !== decodeHeight) {
                    canvas.height = decodeHeight;
                }

                var code = null;
                var imageData = null;
                try {
                    context.drawImage(video, 0, 0, decodeWidth, decodeHeight);
                    imageData = context.getImageData(0, 0, decodeWidth, decodeHeight);
                    code = jsQR(imageData.data, decodeWidth, decodeHeight);
                } catch (e) {
                    // A bad frame must not stop the scanning loop.
                    code = null;
                }
                imageData = null;

                if (code && code.data) {
                    var payload = code.data;
                    code = null;

                    stopCamera(false);
                    clearFrame();

                    if (!payloadPattern.test(payload)) {
                        payload = null;
                        setStatus(message('invalid'), 'danger');
                        setResult(message('invalid'), 'text-danger');
                        clearDetails();
                        return;
                    }

                    verify(payload);
                    return;
                }
                code = null;
            }
        }

        scheduleFrame();
    }

    function startCamera() {
        if (starting || running || stream || submitting) {
            return;
        }

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            setStatus(message('insecure'), 'danger');
            return;
        }

        if (typeof jsQR !== 'function') {
            setStatus(message('unsupported'), 'danger');
            return;
        }

        var activeSession = ++sessionId;
        starting = true;
        setStatus(message('starting'), 'info');
        refreshButtons();

        navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 }
            }
        }).then(function (mediaStream) {
            if (activeSession !== sessionId) {
                mediaStream.getTracks().forEach(function (track) {
                    track.stop();
                });
                return;
            }

            stream = mediaStream;
            video.srcObject = stream;
            return video.play();
        }).then(function () {
            if (activeSession !== sessionId) {
                return;
            }
            starting = false;
            running = true;
            refreshButtons();
            setStatus(message('running'), 'success');
            lastDecodeAt = 0;
            scheduleFrame();
        }).catch(function (error) {
            if (activeSession !== sessionId) {
                return;
            }
            releaseStream();
            starting = false;
            running = false;
            refreshButtons();
            errorStatus(error);
        });
    }

    startBtn.addEventListener('click', startCamera);
    stopBtn.addEventListener('click', function () {
        stopCamera(true);
    });

    window.addEventListener('pagehide', function () {
        stopCamera(false);
    });
    window.addEventListener('beforeunload', function () {
        stopCamera(false);
    });

    clearDetails();
    refreshButtons();
})();
