@extends('layouts.citizen')

@section('title', 'Identity Verification')

{{-- Back button in the layout header: only when the user is NOT identity verified --}}
@unless ($status === 'verified')
    @section('back_url', route('citizen.dashboard'))
@section('back_title', 'Identity Verification')
@endunless

@section('content')
<div @class([
    'w-full space-y-4',
    'pb-20 sm:pb-0' => !in_array($status, ['pending', 'verified']),
])>

    {{-- Header + actions (mobile: fixed bottom bar). Hidden when verified: the ID card takes the page.
         On phones the title text is hidden while the stepper shows; the action bar stays. --}}
    @unless ($status === 'verified')
        <header
            class="border-(--gray-200) dark:border-(--gray-700) {{ in_array($status, ['pending', 'verified']) ? 'space-y-2 border-b' : '' }} pb-0 sm:space-y-2 sm:border-b sm:pb-4">

            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="hidden sm:block">
                    <h1 class="text-(--blue-900) dark:text-(--celadon-500) text-2xl font-bold tracking-tight sm:text-3xl">
                        Identity Verification</h1>
                    <p class="text-(--gray-600) dark:text-(--gray-300) mt-1 text-sm">
                        Verify your identity to request barangay services and edit your profile.</p>
                </div>

                @if (!in_array($status, ['pending', 'verified']))
                    {{-- id="action-bar" lets the script hide Back/Submit while the privacy notice is showing --}}
                    <div id="action-bar"
                        class="border-(--gray-200) bg-(--white) dark:border-(--gray-700) dark:bg-(--gray-900) fixed inset-x-0 bottom-0 z-30 flex items-center gap-2 border-t p-3 shadow-[0_-2px_8px_rgba(0,0,0,0.06)] sm:static sm:z-auto sm:border-0 sm:bg-transparent sm:p-0 sm:shadow-none dark:sm:bg-transparent">
                        @if ($step === 1)
                            <a href="{{ url('/') }}"
                                class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex flex-1 items-center justify-center rounded-md border px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:flex-none sm:py-2">Cancel</a>
                            <button type="submit" form="details-form"
                                class="flex-2 bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:ring-(--blue-600) inline-flex w-full items-center justify-center rounded-md px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto sm:min-w-44 sm:flex-none sm:py-2">Save
                                and continue</button>
                        @else
                            <button type="button" id="back-button"
                                class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex flex-1 items-center justify-center rounded-md border px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:flex-none sm:py-2">Back</button>

                            <div id="next-wrap" class="flex-2 {{ $step === 4 ? 'hidden' : '' }} sm:flex-none">
                                <button type="button" id="next-button"
                                    class="bg-(--blue-600) text-(--white) hover:bg-(--blue-700) focus-visible:ring-(--blue-600) inline-flex w-full items-center justify-center rounded-md px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto sm:min-w-36 sm:py-2">Next</button>
                            </div>

                            <div id="submit-wrap" class="flex-2 {{ $step === 4 ? '' : 'hidden' }} sm:flex-none">
                                <button type="submit" form="document-form" id="submit-button"
                                    class="bg-(--green-700) text-(--white) hover:bg-(--green-600) focus-visible:ring-(--green-500) inline-flex w-full items-center justify-center rounded-md px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 disabled:opacity-60 sm:w-auto sm:min-w-44 sm:py-2">Submit
                                    for verification</button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </header>
    @endunless

    {{-- Stepper (resources/views/components/form/stepper.blade.php) --}}
    <div class="mb-4 px-2 py-2 sm:px-5 sm:py-5 bg-white dark:bg-(--gray-800) rounded-lg shadow-sm ring-1 ring-(--gray-200) dark:ring-(--gray-700)">
        <x-form.stepper id="identity-stepper" title="Verification Setup" :steps="['Personal Info', 'ID Upload', 'Face Scan', 'Review']" :current="$step" />
    </div>

    @if (in_array($status, ['pending', 'verified']))
        @if ($status === 'verified')
            {{-- Digital BarangayChain PH ID (front and back, only for the citizen to view) --}}
            @include('citizen.identity-verifications.digital-id')
        @else
            {{-- Pending: show the submission only --}}
            <section
                class="bg-(--white) ring-(--gray-200) dark:bg-(--gray-800) dark:ring-(--gray-700) rounded-lg p-4 shadow-sm ring-1">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-(--blue-900) dark:text-(--blue-300) text-base font-bold">Your submission</h2>
                    <span
                        class="text-(--amber-500) rounded-full bg-[color-mix(in_srgb,var(--amber-500)_20%,transparent)] px-3 py-1 text-xs font-semibold">Pending
                        review</span>
                </div>

                <dl class="mt-3 grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <dt class="text-(--gray-500) dark:text-(--gray-400)">ID type</dt>
                        <dd class="text-(--gray-900) dark:text-(--gray-50) mt-1 font-medium">
                            {{ $verification->document_type }}</dd>
                    </div>
                    <div>
                        <dt class="text-(--gray-500) dark:text-(--gray-400)">Submitted</dt>
                        <dd class="text-(--gray-900) dark:text-(--gray-50) mt-1 font-medium">
                            {{ $verification->submitted_at->format('M j, Y g:i A') }}</dd>
                    </div>
                </dl>

                <div
                    class="border-(--gray-200) dark:border-(--gray-700) mt-4 flex flex-wrap justify-end gap-3 border-t pt-4 text-sm">
                    <a href="{{ route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'document']) }}"
                        target="_blank" rel="noopener"
                        class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex w-full items-center justify-center rounded-md border px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto sm:py-2">
                        View front of ID
                    </a>

                    @if ($verification->document_back_key)
                        <a href="{{ route('citizen.identity-verification.file', ['verification' => $verification, 'type' => 'document_back']) }}"
                            target="_blank" rel="noopener"
                            class="border-(--gray-300) bg-(--white) text-(--gray-700) hover:bg-(--gray-50) focus-visible:ring-(--blue-300) dark:border-(--gray-600) dark:bg-(--gray-800) dark:text-(--gray-200) dark:hover:bg-(--gray-700) inline-flex w-full items-center justify-center rounded-md border px-5 py-2.5 text-sm font-semibold transition focus-visible:outline-none focus-visible:ring-2 sm:w-auto sm:py-2">
                            View back of ID
                        </a>
                    @endif
                </div>
            </section>
        @endif
    @else
        @if ($status === 'rejected' && filled($user->latestIdentityVerification?->rejection_reason))
            <x-partials.citizen-notice type="amber" title="What to correct before submitting again">
                {{ $user->latestIdentityVerification->rejection_reason }}
            </x-partials.citizen-notice>
        @endif

        {{-- Validation errors --}}
        @if ($errors->any())
            <div role="alert"
                class="border-(--red-600) bg-(--white) text-(--red-600) dark:bg-(--gray-800) rounded-md border p-3 text-sm">
                <p class="font-semibold">
                    {{ $errors->has('submission') ? 'Verification could not be submitted' : 'Please fix the following:' }}
                </p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($step === 1)
            @include('citizen.identity-verifications.steps.details')
        @else
            {{-- STEPS 2 to 4: retain progress in the session until final submission. --}}
            <form id="document-form" method="POST" action="{{ route('citizen.identity-verification.document') }}"
                enctype="multipart/form-data">
                @csrf

                @include('citizen.identity-verifications.steps.id')
                @include('citizen.identity-verifications.steps.selfie')
                @include('citizen.identity-verifications.steps.review')
            </form>

            <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
                (() => {
                    // ---------- Config ----------
                    const backUrl = @json(route('citizen.identity-verification', ['step' => 1]));
                    const VISION = 'https://cdn.jsdelivr.net/npm/@mediapipe/tasks-vision@0.10.14';
                    const MODEL =
                        'https://storage.googleapis.com/mediapipe-models/face_detector/blaze_face_short_range/float16/1/blaze_face_short_range.tflite';
                    const GOOD_FRAMES = 6; // about 1 second of good position (6 x 150 ms)
                    const csrfToken = @json(csrf_token());

                    // ---------- Elements ----------
                    const $ = (id) => document.getElementById(id);
                    const all = (sel) => document.querySelectorAll(sel);

                    const form = $('document-form');
                    const idType = form.elements.document_type;
                    const documentInput = $('document');
                    const documentBackInput = $('document_back');
                    const idDrop = documentInput.closest('[data-upload]');
                    const idBackDrop = documentBackInput.closest('[data-upload]');

                    const selfieInput = $('selfie');
                    const selfieDrop = $('selfie-drop');
                    const selfieImg = selfieDrop.querySelector('img');
                    const selfieError = $('selfie-error');
                    const cameraBox = $('camera-box');
                    const video = $('camera-video');
                    const takeButton = $('take-photo');
                    const retryButton = $('retry-camera');
                    const retakeButton = $('retake-photo');
                    const openCameraButton = $('open-camera');
                    const faceStatus = $('face-status');
                    const faceGuide = $('face-guide');

                    // Step 4 privacy consent modal
                    const privacyConsent = $('privacy-consent-dialog');
                    const reviewContent = $('review-content');
                    const privacyAgree = $('agree_privacy');
                    const actionBar = $('action-bar');

                    // ---------- State ----------
                    let currentStep = @json($step);
                    let hasSavedSelfie = @json(filled($draft['selfie_path'] ?? null) && ($draft['selfie_source'] ?? null) === 'camera');
                    let selfiePreviewUrl = @json($draftPreviewUrls['selfie']);
                    let documentSavedName = @json(filled($draft['document_path'] ?? null) ? 'Saved front of ID' : null);
                    let documentBackSavedName = @json(filled($draft['document_back_key'] ?? null) ? 'Saved back of ID' : null);

                    let cameraStream = null;
                    let cameraSession = 0;
                    let detector = null;
                    let faceTimer = null;
                    let goodFrames = 0;
                    let faceReady = false;

                    // ---------- Photo helpers ----------
                    function setFile(input, file) {
                        const list = new DataTransfer();
                        list.items.add(file);
                        input.files = list.files;
                    }

                    // Switch the selfie circle between "empty" and "has a photo"
                    function showDrop(drop, file) {
                        const filled = drop.querySelector('[data-filled]');
                        drop.querySelector('[data-empty]').classList.toggle('hidden', !!file);
                        drop.querySelector('[data-empty]').classList.toggle('flex', !file);
                        filled.classList.toggle('hidden', !file);
                        filled.classList.toggle('flex', !!file);
                        drop.querySelector('[data-name]').textContent = file ? file.name : '';
                    }

                    function renderSavedSelfie() {
                        if (!hasSavedSelfie || !selfiePreviewUrl) return;

                        selfieImg.src = selfiePreviewUrl;
                        selfieImg.classList.remove('hidden');
                        showDrop(selfieDrop, {
                            name: 'Saved selfie'
                        });
                    }

                    function renderSavedIdPreview(input, previewUrl, displayName, isImage) {
                        const box = input.closest('[data-upload]');
                        const preview = box.querySelector('[data-preview]');
                        box.dataset.savedPreview = previewUrl || '';
                        box.dataset.savedName = displayName || '';
                        box.dataset.savedIsImage = String(isImage);
                        preview.src = isImage ? previewUrl : '';
                        preview.hidden = !isImage;
                        box.querySelector('[data-placeholder]').hidden = isImage;
                        box.querySelector('[data-file]').hidden = !displayName;
                        box.querySelector('[data-name]').textContent = displayName || '';
                        box.querySelector('[data-meta]').textContent = displayName ? 'Saved file' : '';
                        input.value = '';
                    }

                    function updateContinueButton() {
                        const button = $('next-button');
                        if (!button) return;

                        button.firstChild.textContent = currentStep === 2 ? 'Continue ' : 'Next ';
                    }

                    // ---------- Face check ----------
                    function loadDetector() {
                        if (detector) return Promise.resolve(detector);

                        return import(VISION + '/vision_bundle.mjs')
                            .then((v) => v.FilesetResolver.forVisionTasks(VISION + '/wasm').then((files) =>
                                v.FaceDetector.createFromOptions(files, {
                                    baseOptions: {
                                        modelAssetPath: MODEL
                                    },
                                    runningMode: 'VIDEO',
                                    minDetectionConfidence: 0.6,
                                })))
                            .then((d) => (detector = d));
                    }

                    // Enable or disable the Take photo button, show the message, color the circle border
                    function setFace(ok, message) {
                        faceReady = ok;
                        takeButton.disabled = !ok;
                        takeButton.classList.toggle('opacity-50', !ok);
                        takeButton.classList.toggle('cursor-not-allowed', !ok);
                        faceStatus.textContent = message;
                        faceStatus.classList.toggle('text-(--green-600)', ok);
                        faceStatus.classList.toggle('text-(--gray-600)', !ok);
                        faceGuide.classList.toggle('border-(--green-400)', ok);
                        faceGuide.classList.toggle('border-(--gray-300)', !ok);
                    }

                    // Returns '' if the face is in position, or a message about what to fix.
                    // The circle shows only the centered square of the video, so measure against that square.
                    function checkFace(faces) {
                        if (faces.length === 0) return 'No face found. Look at the camera.';
                        if (faces.length > 1) return 'Only one face should be in the picture.';

                        const {
                            boundingBox: box,
                            keypoints
                        } = faces[0];
                        const vw = video.videoWidth;
                        const vh = video.videoHeight;
                        const side = Math.min(vw, vh);
                        const offX = (vw - side) / 2;
                        const offY = (vh - side) / 2;

                        const x = 1 - (box.originX + box.width / 2 - offX) / side; // flipped: the preview is mirrored
                        const y = (box.originY + box.height / 2 - offY) / side;
                        const size = box.height / side;

                        if (size < 0.35) return 'Move closer to the camera.';
                        if (size > 0.7) return 'Move a little farther from the camera.';
                        if (x < 0.38) return 'Move to the right.';
                        if (x > 0.62) return 'Move to the left.';
                        if (y < 0.38) return 'Move down a little.';
                        if (y > 0.62) return 'Move up a little.';

                        // keypoints: 0 and 1 are the eyes, 2 is the nose tip
                        const [eyeA, eyeB, nose] = keypoints;
                        let tilt = Math.abs(Math.atan2((eyeB.y - eyeA.y) * vh, (eyeB.x - eyeA.x) * vw) * 180 / Math.PI);
                        if (tilt > 90) tilt = 180 - tilt;
                        if (tilt > 15) return 'Keep your head straight.';

                        const turn = Math.abs(nose.x - (eyeA.x + eyeB.x) / 2) / (Math.abs(eyeB.x - eyeA.x) || 1);
                        if (turn > 0.35) return 'Look straight at the camera.';

                        return '';
                    }

                    function startFaceCheck(session) {
                        clearInterval(faceTimer);
                        goodFrames = 0;
                        setFace(false, 'Loading face check...');

                        loadDetector().then((d) => {
                            if (session !== cameraSession) return;
                            setFace(false, 'Fit your face inside the circle.');

                            faceTimer = setInterval(() => {
                                if (video.readyState < 2 || !video.videoWidth) return;

                                const message = checkFace(d.detectForVideo(video, performance.now())
                                    .detections);
                                goodFrames = message ? 0 : goodFrames + 1;

                                if (message) setFace(false, message);
                                else if (goodFrames >= GOOD_FRAMES) setFace(true,
                                    'Good! Hold still and take the photo.');
                                else setFace(false, 'Hold still...');
                            }, 150);
                        }).catch(() => {
                            if (session !== cameraSession) return;
                            // Detector could not load (offline, blocked). Do not block the user.
                            setFace(true, 'Face check unavailable. Make sure your face is inside the circle.');
                        });
                    }

                    // ---------- Camera ----------
                    function stopCamera() {
                        cameraSession++;
                        faceReady = false;
                        video.srcObject = null;
                        clearInterval(faceTimer);
                        if (cameraStream) {
                            cameraStream.getTracks().forEach((track) => track.stop());
                            cameraStream = null;
                        }
                        cameraBox.classList.add('hidden');
                        selfieDrop.classList.remove('hidden');
                    }

                    // Open the camera automatically (needs HTTPS or localhost)
                    async function openFaceCamera() {
                        stopCamera();
                        const session = cameraSession;
                        selfieError.textContent = '';
                        retryButton.classList.add('hidden');
                        selfieDrop.classList.add('hidden');
                        cameraBox.classList.remove('hidden');
                        setFace(false, 'Opening camera…');

                        try {
                            const stream = await navigator.mediaDevices.getUserMedia({
                                video: {
                                    facingMode: 'user'
                                }
                            });
                            if (session !== cameraSession) {
                                stream.getTracks().forEach((track) => track.stop());
                                return;
                            }
                            cameraStream = stream;
                            video.srcObject = stream;
                            startFaceCheck(session);
                        } catch {
                            if (session !== cameraSession) return;
                            setFace(false, 'Camera is blocked. Allow camera access in your browser, then tap Try again.');
                            retryButton.classList.remove('hidden');
                        }
                    }

                    retryButton.addEventListener('click', openFaceCamera);
                    openCameraButton?.addEventListener('click', openFaceCamera);

                    // Take a photo (only when the face is in position), cropped to the visible circle square
                    takeButton.addEventListener('click', () => {
                        if (!faceReady) return;

                        const side = Math.min(video.videoWidth, video.videoHeight);
                        const canvas = document.createElement('canvas');
                        canvas.width = canvas.height = side;
                        canvas.getContext('2d').drawImage(
                            video,
                            (video.videoWidth - side) / 2, (video.videoHeight - side) / 2, side, side,
                            0, 0, side, side,
                        );

                        canvas.toBlob((blob) => {
                            const file = new File([blob], 'selfie.jpg', {
                                type: 'image/jpeg'
                            });

                            setFile(selfieInput, file);
                            $('selfie-source').value = 'camera';
                            selfieError.textContent = '';
                            selfieImg.src = URL.createObjectURL(blob);
                            selfieImg.classList.remove('hidden');
                            showDrop(selfieDrop, file);
                            stopCamera();
                        }, 'image/jpeg', 0.85);
                    });

                    // Retake: discard the current photo and reopen the camera
                    retakeButton.addEventListener('click', () => {
                        hasSavedSelfie = false;
                        selfiePreviewUrl = null;
                        selfieInput.value = '';
                        selfieInput.required = true;
                        selfieImg.classList.add('hidden');
                        showDrop(selfieDrop, null);
                        openFaceCamera();
                    });

                    // ---------- Review ----------
                    function fillReview() {
                        $('review-type').textContent = idType.value;

                        [{
                                input: documentInput,
                                drop: idDrop,
                                image: $('review-id-front'),
                                name: $('review-id-front-empty'),
                                savedName: documentSavedName
                            },
                            {
                                input: documentBackInput,
                                drop: idBackDrop,
                                image: $('review-id-back'),
                                name: $('review-id-back-empty'),
                                savedName: documentBackSavedName
                            },
                        ].forEach(({
                            input,
                            drop,
                            image,
                            name,
                            savedName
                        }) => {
                            const preview = drop.querySelector('img');
                            const showImage = !preview.hidden;
                            const file = input.files[0];
                            image.src = showImage ? preview.src : '';
                            image.classList.toggle('hidden', !showImage);
                            name.textContent = showImage ? '' : file?.name || savedName || '';
                        });

                        $('review-selfie').src = selfieImg.src;
                        $('review-selfie').classList.remove('hidden');
                    }

                    // ---------- Privacy consent (step 4) ----------
                    $('privacy-accept').addEventListener('click', () => {
                        privacyAgree.value = '1';
                        privacyConsent.close();
                        reviewContent.classList.remove('hidden');
                        if (actionBar) actionBar.style.display = '';
                        $('review-heading').focus({
                            preventScroll: true
                        });
                        window.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    });

                    // Cancel or Escape returns to the face scan step without consent.
                    function cancelPrivacyConsent() {
                        privacyAgree.value = '';
                        if (privacyConsent.open) privacyConsent.close();
                        goToStep(3);
                    }

                    $('privacy-cancel').addEventListener('click', cancelPrivacyConsent);
                    privacyConsent.addEventListener('cancel', (event) => {
                        event.preventDefault();
                        cancelPrivacyConsent();
                    });

                    // ---------- Steps ----------
                    function updateStepFields(step) {
                        all('[data-panel] input, [data-panel] select').forEach((field) => {
                            field.disabled = Number(field.closest('[data-panel]').dataset.panel) !== step;
                        });
                    }

                    function goToStep(step) {
                        stopCamera();
                        currentStep = step;

                        all('[data-panel]').forEach((panel) => {
                            panel.classList.toggle('hidden', Number(panel.dataset.panel) !== step);
                        });

                        // The animated stepper component moves the line, dot and check for us
                        Stepper.set('identity-stepper', step);
                        updateStepFields(step);

                        // Submit shows ONLY on the last step, Next shows on the others
                        $('next-wrap').classList.toggle('hidden', step === 4);
                        $('submit-wrap').classList.toggle('hidden', step !== 4);
                        updateContinueButton();

                        if (step === 3 && !hasSavedSelfie && !selfieInput.files.length) openFaceCamera();

                        if (step === 4) {
                            // Require consent before showing the review.
                            privacyAgree.value = '';
                            fillReview();
                            reviewContent.classList.add('hidden');
                            if (actionBar) actionBar.style.display = 'none';
                            if (!privacyConsent.open) privacyConsent.showModal();
                        } else {
                            if (privacyConsent.open) privacyConsent.close();
                            reviewContent.classList.add('hidden');
                            if (actionBar) actionBar.style.display = '';
                        }

                        window.scrollTo({
                            top: 0,
                            behavior: 'smooth'
                        });
                    }

                    // ---------- Save step (AJAX) ----------
                    function showStepErrors(step, errors) {
                        const box = $(step === 2 ? 'id-server-errors' : 'selfie-server-errors');
                        const messages = Object.values(errors || {}).flat();
                        box.textContent = messages.length ?
                            messages.join(' ') :
                            'We could not save your progress. Check your connection and try again.';
                        box.classList.remove('hidden');
                        box.scrollIntoView({
                            block: 'center'
                        });
                    }

                    function clearStepErrors(step) {
                        const box = $(step === 2 ? 'id-server-errors' : 'selfie-server-errors');
                        box.textContent = '';
                        box.classList.add('hidden');
                    }

                    async function saveStep(step) {
                        const payload = new FormData();
                        let endpoint;

                        if (step === 2) {
                            endpoint = @json(route('citizen.identity-verification.id'));
                            payload.append('document_type', idType.value);
                            if (documentInput.files[0]) payload.append('document', documentInput.files[0]);
                            if (documentBackInput.files[0]) payload.append('document_back', documentBackInput.files[0]);
                        } else {
                            endpoint = @json(route('citizen.identity-verification.selfie'));
                            payload.append('selfie_source', $('selfie-source').value);
                            if (selfieInput.files[0]) payload.append('selfie', selfieInput.files[0]);
                        }

                        const button = $('next-button');
                        const buttonHtml = button.innerHTML;
                        button.disabled = true;
                        button.textContent = 'Saving...';
                        clearStepErrors(step);

                        try {
                            const response = await fetch(endpoint, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrfToken,
                                },
                                body: payload,
                            });
                            const result = await response.json().catch(() => ({}));

                            if (response.status === 422) {
                                showStepErrors(step, result.errors);
                                return;
                            }

                            if (!response.ok || !result.ok) {
                                showStepErrors(step, result.errors || {});
                                return;
                            }

                            if (step === 2) {
                                documentSavedName = 'Saved front of ID';
                                renderSavedIdPreview(documentInput, result.document_preview_url, documentSavedName,
                                    !result.document_is_pdf);
                                documentInput.removeAttribute('required');

                                documentBackSavedName = 'Saved back of ID';
                                renderSavedIdPreview(documentBackInput, result.document_back_preview_url,
                                    documentBackSavedName, !result.document_back_is_pdf);
                                documentBackInput.removeAttribute('required');
                            } else {
                                hasSavedSelfie = true;
                                selfiePreviewUrl = result.selfie_preview_url;
                                selfieInput.value = '';
                                selfieInput.removeAttribute('required');
                                renderSavedSelfie();
                            }

                            goToStep(step + 1);
                        } catch {
                            showStepErrors(step, {});
                        } finally {
                            button.innerHTML = buttonHtml;
                            button.disabled = false;
                            updateContinueButton();
                        }
                    }

                    // ---------- Navigation ----------
                    // Next: check the current step, save it, and only then advance
                    $('next-button').addEventListener('click', () => {
                        const fields = all(
                            `[data-panel="${currentStep}"] input, [data-panel="${currentStep}"] select`);
                        const invalid = Array.from(fields).filter((field) => !field.checkValidity());

                        if (!invalid.length) {
                            saveStep(currentStep);
                            return;
                        }

                        // Hidden fields (like the selfie file input) cannot show a browser tooltip
                        if (invalid.some((field) => !field.getClientRects().length)) {
                            showStepErrors(currentStep, invalid.map((field) => field.dataset.errorMessage || field
                                .validationMessage));
                        } else {
                            invalid[0].focus();
                            invalid[0].closest('[data-upload], section')?.scrollIntoView({
                                block: 'center'
                            });
                        }
                    });

                    // Back: from step 2 go back to the personal information page
                    $('back-button').addEventListener('click', () => {
                        if (currentStep === 2) window.location.href = backUrl;
                        else goToStep(currentStep - 1);
                    });

                    // Pressing Enter goes to the next step instead of submitting
                    form.addEventListener('keydown', (e) => {
                        if (e.key === 'Enter' && e.target.tagName === 'INPUT' && currentStep < 4) {
                            e.preventDefault();
                            $('next-button').click();
                        }
                    });

                    // Only submit on the last step (after the privacy notice is accepted), and stop double submit
                    form.addEventListener('submit', (e) => {
                        if (currentStep !== 4 || privacyAgree.value !== '1') e.preventDefault();
                        else $('submit-button').disabled = true;
                    });

                    renderSavedSelfie();
                    goToStep(currentStep);
                })();
            </script>
        @endif

        {{-- Inline validation hints (details form + document form) --}}
        <script @if (app()->bound('csp-nonce')) nonce="{{ app('csp-nonce') }}" @endif>
            (() => {
                const form = document.querySelector('#details-form, #document-form');
                if (!form) return;

                if (form.id === 'details-form') {
                    const dependents = form.querySelectorAll('[data-address-after]');
                    const syncAddress = () => {
                        for (const group of dependents) {
                            const parent = form.elements.namedItem(group.dataset.addressAfter);
                            group.hidden = parent.disabled || !parent.value.trim();
                            group.querySelector('input').disabled = group.hidden;
                        }
                    };
                    form.addEventListener('input', syncAddress);
                    form.addEventListener('change', syncAddress);
                    window.addEventListener('pageshow', syncAddress);
                    syncAddress();
                }

                const hintFor = (field) => field.closest('[data-upload]')?.querySelector('[data-error]') ||
                    form.querySelector(`[data-error-for="${field.name}"]`) ||
                    document.getElementById(field.name + '-error');

                form.addEventListener('invalid', ({
                    target: field
                }) => {
                    const hint = hintFor(field);
                    if (!hint) return;
                    hint.id ||= field.id + '-error';
                    hint.textContent = field.dataset.errorMessage || field.validationMessage;
                    hint.classList.remove('hidden');
                    field.setAttribute('aria-invalid', 'true');
                    field.setAttribute('aria-describedby', hint.id);
                }, true);

                form.addEventListener('change', ({
                    target: field
                }) => {
                    if (!field.validity?.valid || !field.hasAttribute('aria-invalid')) return;
                    const hint = hintFor(field);
                    if (hint) hint.textContent = '';
                    field.removeAttribute('aria-invalid');
                }, true);
            })();
        </script>
    @endif
</div>
@endsection
@section('hide_footer', true)
