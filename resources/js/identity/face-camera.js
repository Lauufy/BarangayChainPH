const VISION = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
const MODEL = 'https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite';
const GOOD_FRAMES = 6;
let detectorPromise;

function loadDetector() {
    detectorPromise ??= import(/* @vite-ignore */ VISION + '/vision_bundle.mjs')
        .then(async vision => vision.FaceDetector.createFromOptions(
            await vision.FilesetResolver.forVisionTasks(VISION + '/wasm'),
            { baseOptions: { modelAssetPath: MODEL }, runningMode: 'VIDEO', minDetectionConfidence: 0.6 },
        ))
        .catch(error => {
            detectorPromise = null;
            throw error;
        });

    return detectorPromise;
}

function checkFace(faces, width, height) {
    if (faces.length === 0) return 'No face found. Look at the camera.';
    if (faces.length > 1) return 'Only one face should be in the picture.';

    const { boundingBox: box, keypoints } = faces[0];
    const side = Math.min(width, height);
    const x = 1 - (box.originX + box.width / 2 - (width - side) / 2) / side;
    const y = (box.originY + box.height / 2 - (height - side) / 2) / side;
    const size = box.height / side;

    if (size < 0.35) return 'Move closer to the camera.';
    if (size > 0.7) return 'Move a little farther from the camera.';
    if (x < 0.38) return 'Move to the right.';
    if (x > 0.62) return 'Move to the left.';
    if (y < 0.38) return 'Move down a little.';
    if (y > 0.62) return 'Move up a little.';

    const [eyeA, eyeB, nose] = keypoints;
    const tilt = Math.abs(Math.atan2((eyeB.y - eyeA.y) * height, (eyeB.x - eyeA.x) * width) * 180 / Math.PI);
    if (Math.min(tilt, 180 - tilt) > 15) return 'Keep your head straight.';

    const turn = Math.abs(nose.x - (eyeA.x + eyeB.x) / 2) / (Math.abs(eyeB.x - eyeA.x) || 1);
    return turn > 0.35 ? 'Look straight at the camera.' : '';
}

export function createFaceCamera(panel, onCapture, filename = 'selfie.jpg') {
    const video = panel.querySelector('[data-face-video]');
    const guide = panel.querySelector('[data-face-guide]');
    const status = panel.querySelector('[data-face-status]');
    const capture = panel.querySelector('[data-face-capture]');
    const retry = panel.querySelector('[data-face-retry]');
    let session = 0;
    let faceTimer;
    let encoding = false;

    function showStatus(message, ready = false) {
        capture.disabled = !ready || encoding;
        if (status.textContent !== message) status.textContent = message;
        guide.classList.toggle('border-(--green-400)', ready);
        guide.classList.toggle('border-(--gray-300)', !ready);
    }

    function close() {
        session++;
        clearInterval(faceTimer);
        encoding = false;
        video.srcObject?.getTracks().forEach(track => track.stop());
        video.srcObject = null;
        panel.classList.add('hidden');
    }

    async function open() {
        close();
        const currentSession = session;
        panel.classList.remove('hidden');
        retry.classList.add('hidden');
        showStatus('Opening camera…');

        try {
            const stream = await navigator.mediaDevices.getUserMedia({ audio: false, video: { facingMode: 'user' } });
            if (currentSession !== session) {
                stream.getTracks().forEach(track => track.stop());
                return;
            }

            video.srcObject = stream;
            await video.play();
        } catch {
            if (currentSession !== session) return;
            close();
            panel.classList.remove('hidden');
            retry.classList.remove('hidden');
            showStatus('Camera unavailable. Check your browser’s camera permission, then try again.');
            return;
        }

        if (currentSession !== session) return;
        showStatus('Loading face check…');
        let detector;
        try {
            detector = await loadDetector();
        } catch {
            if (currentSession === session) showStatus('Face check unavailable. Center your face inside the circle.', true);
            return;
        }

        if (currentSession !== session) return;
        let goodFrames = 0;
        showStatus('Fit your face inside the circle.');
        faceTimer = setInterval(() => {
            if (video.readyState < 2 || !video.videoWidth) return;

            try {
                const { detections } = detector.detectForVideo(video, performance.now());
                const message = checkFace(detections, video.videoWidth, video.videoHeight);
                goodFrames = message ? 0 : goodFrames + 1;
                const ready = goodFrames >= GOOD_FRAMES;
                showStatus(message || (ready ? 'Good! Hold still and take the photo.' : 'Hold still…'), ready);
            } catch {
                clearInterval(faceTimer);
                showStatus('Face check unavailable. Center your face inside the circle.', true);
            }
        }, 150);
    }

    retry.addEventListener('click', open);
    capture.addEventListener('click', () => {
        if (capture.disabled || !video.videoWidth || !video.videoHeight) return;

        const currentSession = session;
        encoding = true;
        capture.disabled = true;
        const side = Math.min(video.videoWidth, video.videoHeight);
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = Math.min(side, 1280);
        canvas.getContext('2d').drawImage(
            video, (video.videoWidth - side) / 2, (video.videoHeight - side) / 2, side, side,
            0, 0, canvas.width, canvas.height,
        );

        canvas.toBlob(blob => {
            if (currentSession !== session) return;
            encoding = false;
            if (!blob) {
                showStatus('The photo could not be captured. Try again.', true);
                return;
            }

            close();
            onCapture(new File([blob], filename, { type: 'image/jpeg' }));
        }, 'image/jpeg', 0.85);
    });

    return { open, close };
}
