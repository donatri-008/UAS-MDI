@extends('emotion.layout')

@section('title', 'Kamera - Deteksi Emosi')

@section('content')
<div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

    {{-- Kolom kiri: kamera --}}
    <div class="lg:col-span-2 space-y-6">

        <div class="panel">
            <div class="flex items-center justify-between px-4 py-3 border-b border-line">
                <div class="flex items-center gap-3">
                    <span id="statusDot" class="dot"></span>
                    <span id="statusText" class="text-sm text-muted">Kamera belum aktif</span>
                </div>
                <div>
                    <button id="btnStart" class="btn btn-primary">Mulai</button>
                    <button id="btnStop" class="btn btn-outline hidden">Hentikan</button>
                </div>
            </div>

            <div class="relative bg-ink" style="aspect-ratio:4/3">
                <video id="video" class="w-full h-full object-cover" autoplay muted playsinline></video>
                <canvas id="canvasOverlay" class="absolute inset-0 w-full h-full pointer-events-none"></canvas>

                <div id="cameraPlaceholder"
                     class="absolute inset-0 flex items-center justify-center text-center px-6 text-white/60 text-sm">
                    Tekan Mulai dan izinkan akses kamera untuk memulai deteksi.
                </div>

                <div id="emotionBadge"
                     class="absolute top-4 left-4 bg-white rounded px-3 py-2 text-sm hidden">
                    <span id="badgeEmotion" class="font-semibold"></span>
                    <span id="badgeConf" class="text-muted ml-2"></span>
                </div>

                <div id="noFaceWarning"
                     class="absolute bottom-4 left-4 bg-white text-ink text-sm px-3 py-1.5 rounded hidden">
                    Wajah tidak terdeteksi
                </div>
            </div>
        </div>

        <div class="panel p-5">
            <h2 class="font-semibold">Grad-CAM</h2>
            <p class="text-sm text-muted mt-1 mb-4">Bagian wajah yang paling memengaruhi prediksi model.</p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 items-start">
                <div id="gradcamContainer" class="bg-page border border-line rounded" style="aspect-ratio:1">
                    <img id="gradcamImg" src="" alt="Heatmap Grad-CAM" class="w-full h-full object-contain hidden">
                    <div id="gradcamPlaceholder"
                         class="w-full h-full flex items-center justify-center bg-white text-sm text-muted px-4 text-center">
                        Heatmap muncul setelah ada hasil deteksi.
                    </div>
                </div>
                <div>
                    <div class="heat-scale"></div>
                    <div class="flex justify-between text-xs text-muted mt-2">
                        <span>Pengaruh rendah</span>
                        <span>Pengaruh tinggi</span>
                    </div>
                </div>
            </div>
        </div>

        <canvas id="captureCanvas" class="hidden"></canvas>
    </div>

    {{-- Kolom kanan: hasil --}}
    <aside class="panel divide-line">

        <section class="p-5">
            <h2 class="text-sm text-muted">Emosi terdeteksi</h2>
            <div id="mainEmotion" class="text-3xl font-semibold tracking-tight mt-2">-</div>
            <div id="mainConf" class="text-sm text-muted mt-1">Keyakinan: -</div>
            <div id="faceStatus" class="text-sm text-muted mt-1"></div>
        </section>

        <section class="p-5">
            <h2 class="text-sm text-muted mb-4">Distribusi probabilitas</h2>
            <div id="probBars" class="space-y-3">
                @foreach(['angry'=>'Marah','disgust'=>'Jijik','fear'=>'Takut','happy'=>'Senang','neutral'=>'Netral','sad'=>'Sedih','surprise'=>'Terkejut'] as $emotion => $label)
                <div>
                    <div class="flex justify-between text-sm mb-1.5">
                        <span>{{ $label }}</span>
                        <span id="prob_{{ $emotion }}" class="text-muted">0%</span>
                    </div>
                    <div class="bar-track">
                        <div id="bar_{{ $emotion }}" class="bar-fill"></div>
                    </div>
                </div>
                @endforeach
            </div>
        </section>

        <section class="p-5">
            <h2 class="text-sm text-muted mb-3">Statistik sesi</h2>
            <dl class="grid grid-cols-2 gap-y-4">
                <div>
                    <dt class="text-xs text-muted">Frame diproses</dt>
                    <dd id="statFrames" class="text-xl font-semibold">0</dd>
                </div>
                <div>
                    <dt class="text-xs text-muted">FPS efektif</dt>
                    <dd id="statFps" class="text-xl font-semibold">0</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-xs text-muted">Emosi dominan</dt>
                    <dd id="statDominant" class="text-xl font-semibold">-</dd>
                </div>
            </dl>
        </section>
    </aside>
</div>
@endsection

@push('scripts')
<script>
// Config
const PREDICT_URL    = "{{ route('emotion.predict') }}";
const CSRF_TOKEN     = document.querySelector('meta[name="csrf-token"]').content;
const FRAME_INTERVAL = 500; // ms antar inference

// State
let stream       = null;
let intervalId   = null;
let isProcessing = false;
let frameCount   = 0;
let startTime    = null;
let emotionCount = {};

const EMOTIONS = ['angry','disgust','fear','happy','neutral','sad','surprise'];
const LABEL_ID = {
    angry:'Marah', disgust:'Jijik', fear:'Takut', happy:'Senang',
    neutral:'Netral', sad:'Sedih', surprise:'Terkejut'
};

// DOM refs
const video             = document.getElementById('video');
const captureCanvas     = document.getElementById('captureCanvas');
const overlayCanvas     = document.getElementById('canvasOverlay');
const statusDot         = document.getElementById('statusDot');
const statusText        = document.getElementById('statusText');
const btnStart          = document.getElementById('btnStart');
const btnStop           = document.getElementById('btnStop');
const cameraPlaceholder = document.getElementById('cameraPlaceholder');

// Camera
btnStart.addEventListener('click', async () => {
    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { width: 640, height: 480, facingMode: 'user' }
        });
        video.srcObject = stream;
        await video.play();

        cameraPlaceholder.classList.add('hidden');
        btnStart.classList.add('hidden');
        btnStop.classList.remove('hidden');
        setStatus('active', 'Kamera aktif, mendeteksi');

        overlayCanvas.width  = video.videoWidth  || 640;
        overlayCanvas.height = video.videoHeight || 480;

        startTime    = Date.now();
        emotionCount = {};
        frameCount   = 0;

        intervalId = setInterval(captureAndPredict, FRAME_INTERVAL);
    } catch (err) {
        setStatus('error', 'Akses kamera ditolak: ' + err.message);
    }
});

btnStop.addEventListener('click', stopCamera);

function stopCamera() {
    clearInterval(intervalId);
    if (stream) stream.getTracks().forEach(t => t.stop());
    stream = null;
    video.srcObject = null;
    cameraPlaceholder.classList.remove('hidden');
    btnStop.classList.add('hidden');
    btnStart.classList.remove('hidden');
    setStatus('idle', 'Kamera dihentikan');
    clearOverlay();
}

// Capture and predict
async function captureAndPredict() {
    if (isProcessing || !stream || video.readyState < 2) return;
    isProcessing = true;

    captureCanvas.width  = video.videoWidth  || 640;
    captureCanvas.height = video.videoHeight || 480;
    const ctx = captureCanvas.getContext('2d');
    ctx.drawImage(video, 0, 0);

    const base64 = captureCanvas.toDataURL('image/jpeg', 0.7).split(',')[1];

    try {
        const res = await fetch(PREDICT_URL, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': CSRF_TOKEN,
            },
            body: JSON.stringify({ image: base64 }),
        });

        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        if (data.error) throw new Error(data.error);

        frameCount++;
        renderResult(data);
        updateStats(data.emotion);
    } catch (err) {
        console.error('Predict error:', err);
        setStatus('error', 'Error: ' + err.message);
    } finally {
        isProcessing = false;
    }
}

// Render
function renderResult(data) {
    const { emotion, confidence, probabilities, gradcam_base64, face_found } = data;
    const label = LABEL_ID[emotion] || emotion;

    document.getElementById('emotionBadge').classList.remove('hidden');
    document.getElementById('badgeEmotion').textContent = label;
    document.getElementById('badgeConf').textContent    = confidence.toFixed(1) + '%';

    document.getElementById('mainEmotion').textContent = label;
    document.getElementById('mainConf').textContent    = `Keyakinan: ${confidence.toFixed(1)}%`;
    document.getElementById('faceStatus').textContent  =
        face_found ? 'Wajah terdeteksi' : 'Wajah tidak terdeteksi, gambar penuh dipakai';

    document.getElementById('noFaceWarning').classList.toggle('hidden', face_found);

    EMOTIONS.forEach(em => {
        const pct = ((probabilities[em] || 0) * 100).toFixed(1);
        document.getElementById(`prob_${em}`).textContent = pct + '%';
        const bar = document.getElementById(`bar_${em}`);
        bar.style.width = pct + '%';
        bar.classList.toggle('is-top', em === emotion);
    });

    if (gradcam_base64) {
        const img = document.getElementById('gradcamImg');
        img.src = 'data:image/png;base64,' + gradcam_base64;
        img.classList.remove('hidden');
        document.getElementById('gradcamPlaceholder').classList.add('hidden');
    }
}

function updateStats(emotion) {
    emotionCount[emotion] = (emotionCount[emotion] || 0) + 1;
    const elapsed = (Date.now() - startTime) / 1000;

    document.getElementById('statFrames').textContent = frameCount;
    document.getElementById('statFps').textContent    = (frameCount / elapsed).toFixed(1);

    const dominant = Object.entries(emotionCount).sort((a, b) => b[1] - a[1])[0];
    if (dominant) {
        document.getElementById('statDominant').textContent = LABEL_ID[dominant[0]] || dominant[0];
    }
}

function setStatus(type, msg) {
    const cls = { active: 'dot-active', error: 'dot-error', idle: '' };
    statusDot.className = 'dot ' + (cls[type] || '');
    statusText.textContent = msg;
}

function clearOverlay() {
    const ctx = overlayCanvas.getContext('2d');
    ctx.clearRect(0, 0, overlayCanvas.width, overlayCanvas.height);
    document.getElementById('emotionBadge').classList.add('hidden');
    document.getElementById('noFaceWarning').classList.add('hidden');
}
</script>
@endpush