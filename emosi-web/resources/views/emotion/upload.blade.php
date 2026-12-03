@extends('emotion.layout')

@section('title', 'Unggah Gambar - Deteksi Emosi')

@section('content')
<div class="max-w-4xl mx-auto">

    <div class="mb-6">
        <h1 class="text-2xl font-semibold tracking-tight">Deteksi dari gambar</h1>
        <p class="text-muted mt-1">Unggah foto wajah untuk melihat emosi terdeteksi dan heatmap Grad-CAM.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-start">

        {{-- Unggah --}}
        <div class="panel p-5">
            <h2 class="font-semibold mb-4">Gambar</h2>

            <div id="dropZone" tabindex="0" role="button" aria-label="Pilih gambar"
                 class="border border-dashed border-[#b9c0c5] rounded p-8 text-center cursor-pointer
                        hover:bg-page transition-colors"
                 onclick="document.getElementById('fileInput').click()"
                 onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click();}">
                <svg class="w-8 h-8 mx-auto mb-3 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"></path>
                    <path d="M4 15v3a2 2 0 002 2h12a2 2 0 002-2v-3"></path>
                </svg>
                <p class="font-medium">Pilih gambar atau seret ke sini</p>
                <p class="text-sm text-muted mt-1">JPG, PNG, atau GIF, maksimal 5 MB</p>
            </div>
            <input type="file" id="fileInput" accept="image/*" class="hidden">

            <div id="previewContainer" class="mt-4 hidden">
                <img id="previewImg" src="" alt="Pratinjau gambar"
                     class="w-full rounded border border-line object-contain max-h-64 bg-page">
                <button id="btnAnalyze" class="btn btn-primary w-full mt-4">
                    <span id="btnText">Analisis emosi</span>
                    <svg id="spinner" class="w-4 h-4 animate-spin hidden" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
                    </svg>
                </button>
            </div>

            <p id="errorMsg" class="text-sm mt-4 hidden" style="color:#c0392b" role="alert"></p>
        </div>

        {{-- Hasil --}}
        <div class="panel p-5">
            <h2 class="font-semibold mb-4">Hasil analisis</h2>

            <p id="resultEmpty" class="text-sm text-muted py-10 text-center">
                Unggah gambar lalu tekan Analisis emosi.
            </p>

            <div id="resultContent" class="hidden">
                <div class="mb-6">
                    <div id="uploadEmotion" class="text-3xl font-semibold tracking-tight">-</div>
                    <div id="uploadConf" class="text-sm text-muted mt-1">-</div>
                    <div id="uploadFaceStatus" class="text-sm mt-1"></div>
                </div>

                <div class="space-y-3 mb-6">
                    @foreach(['angry'=>'Marah','disgust'=>'Jijik','fear'=>'Takut','happy'=>'Senang','neutral'=>'Netral','sad'=>'Sedih','surprise'=>'Terkejut'] as $emotion => $label)
                    <div>
                        <div class="flex justify-between text-sm mb-1.5">
                            <span>{{ $label }}</span>
                            <span id="up_prob_{{ $emotion }}" class="text-muted">0%</span>
                        </div>
                        <div class="bar-track">
                            <div id="up_bar_{{ $emotion }}" class="bar-fill"></div>
                        </div>
                    </div>
                    @endforeach
                </div>

                <div>
                    <h3 class="text-sm text-muted mb-2">Grad-CAM</h3>
                    <img id="uploadGradcam" src="" alt="Heatmap Grad-CAM" class="w-full rounded border border-line">
                    <div class="heat-scale mt-3"></div>
                    <div class="flex justify-between text-xs text-muted mt-2">
                        <span>Pengaruh rendah</span>
                        <span>Pengaruh tinggi</span>
                    </div>
                </div>

                <button id="btnReset" type="button" class="btn btn-outline w-full mt-6">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 16V4m0 0L7.5 8.5M12 4l4.5 4.5"></path>
                        <path d="M4 15v3a2 2 0 002 2h12a2 2 0 002-2v-3"></path>
                    </svg>
                    <span>Unggah foto lain</span>
                </button>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const UPLOAD_URL = "{{ route('emotion.upload-predict') }}";
const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').content;
const EMOTIONS   = ['angry','disgust','fear','happy','neutral','sad','surprise'];
const LABEL_ID   = {
    angry:'Marah', disgust:'Jijik', fear:'Takut', happy:'Senang',
    neutral:'Netral', sad:'Sedih', surprise:'Terkejut'
};
const MAX_BYTES  = 5 * 1024 * 1024;

const fileInput        = document.getElementById('fileInput');
const previewImg       = document.getElementById('previewImg');
const previewContainer = document.getElementById('previewContainer');
const btnAnalyze       = document.getElementById('btnAnalyze');
const spinner          = document.getElementById('spinner');
const btnText          = document.getElementById('btnText');
const dropZone         = document.getElementById('dropZone');
const errorMsg         = document.getElementById('errorMsg');

let currentFile = null;

function showError(msg) {
    errorMsg.textContent = msg;
    errorMsg.classList.toggle('hidden', !msg);
}

// Pilih file
fileInput.addEventListener('change', e => {
    const file = e.target.files[0];
    if (file) loadFile(file);
});

// Drag and drop
dropZone.addEventListener('dragover', e => { e.preventDefault(); dropZone.classList.add('bg-page'); });
dropZone.addEventListener('dragleave', () => dropZone.classList.remove('bg-page'));
dropZone.addEventListener('drop', e => {
    e.preventDefault();
    dropZone.classList.remove('bg-page');
    const file = e.dataTransfer.files[0];
    if (file && file.type.startsWith('image/')) loadFile(file);
    else showError('File harus berupa gambar.');
});

function loadFile(file) {
    if (file.size > MAX_BYTES) {
        showError('Ukuran gambar melebihi 5 MB. Pilih gambar yang lebih kecil.');
        return;
    }
    showError('');
    currentFile = file;

    const reader = new FileReader();
    reader.onload = e => {
        previewImg.src = e.target.result;
        previewContainer.classList.remove('hidden');
    };
    reader.readAsDataURL(file);

    document.getElementById('resultEmpty').classList.remove('hidden');
    document.getElementById('resultContent').classList.add('hidden');
}

// Unggah foto lain
document.getElementById('btnReset').addEventListener('click', () => {
    currentFile = null;
    fileInput.value = '';
    previewImg.src = '';
    previewContainer.classList.add('hidden');
    document.getElementById('resultContent').classList.add('hidden');
    document.getElementById('resultEmpty').classList.remove('hidden');
    showError('');
    window.scrollTo({ top: 0, behavior: 'smooth' });
    fileInput.click();
});

// Analisis
btnAnalyze.addEventListener('click', async () => {
    if (!currentFile) return;

    showError('');
    btnText.textContent = 'Menganalisis';
    spinner.classList.remove('hidden');
    btnAnalyze.disabled = true;

    const formData = new FormData();
    formData.append('image', currentFile);
    formData.append('_token', CSRF_TOKEN);

    try {
        const res = await fetch(UPLOAD_URL, { method: 'POST', body: formData });
        if (!res.ok) throw new Error(`HTTP ${res.status}`);
        const data = await res.json();
        if (data.error) throw new Error(data.error);
        renderResult(data);
    } catch (err) {
        showError('Analisis gagal: ' + err.message);
    } finally {
        btnText.textContent = 'Analisis emosi';
        spinner.classList.add('hidden');
        btnAnalyze.disabled = false;
    }
});

function renderResult(data) {
    const { emotion, confidence, probabilities, gradcam_base64, face_found } = data;

    document.getElementById('resultEmpty').classList.add('hidden');
    document.getElementById('resultContent').classList.remove('hidden');

    document.getElementById('uploadEmotion').textContent = LABEL_ID[emotion] || emotion;
    document.getElementById('uploadConf').textContent    = `Keyakinan: ${confidence.toFixed(1)}%`;

    const face = document.getElementById('uploadFaceStatus');
    face.textContent = face_found
        ? 'Wajah terdeteksi'
        : 'Wajah tidak terdeteksi, gambar penuh dipakai';
    face.className = 'text-sm mt-1 ' + (face_found ? 'text-muted' : '');
    face.style.color = face_found ? '' : '#b45309';

    EMOTIONS.forEach(em => {
        const pct = ((probabilities[em] || 0) * 100).toFixed(1);
        document.getElementById(`up_prob_${em}`).textContent = pct + '%';
        const bar = document.getElementById(`up_bar_${em}`);
        bar.style.width = pct + '%';
        bar.classList.toggle('is-top', em === emotion);
    });

    if (gradcam_base64) {
        document.getElementById('uploadGradcam').src = 'data:image/png;base64,' + gradcam_base64;
    }
}
</script>
@endpush