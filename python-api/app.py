"""
Flask Inference API - Deteksi Emosi Wajah
Model: FaceNetEmosi (InceptionResnetV1 VGGFace2 + custom head)
7 Kelas: angry, disgust, fear, happy, neutral, sad, surprise
"""

import os
import io
import base64
import logging

import cv2
import numpy as np
import torch
import torch.nn as nn
import torch.nn.functional as F
from PIL import Image
from flask import Flask, request, jsonify
from flask_cors import CORS
from torchvision import transforms
from facenet_pytorch import InceptionResnetV1

# ── Logging ────────────────────────────────────────────────────────────────
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)

# ── Flask App ──────────────────────────────────────────────────────────────
app = Flask(__name__)
CORS(app)  # allow Laravel origin

# ── Config ─────────────────────────────────────────────────────────────────
MODEL_PATH  = os.getenv("MODEL_PATH", "model/model_terbaik.pt")
IMG_SIZE    = 128
DEVICE      = torch.device("cuda" if torch.cuda.is_available() else "cpu")
CLASS_NAMES = ["angry", "disgust", "fear", "happy", "neutral", "sad", "surprise"]

EMOJI_MAP = {
    "angry":    "😠",
    "disgust":  "🤢",
    "fear":     "😨",
    "happy":    "😊",
    "neutral":  "😐",
    "sad":      "😢",
    "surprise": "😮",
}

# ── Model Definition (sama persis dengan notebook) ─────────────────────────
class FaceNetEmosi(nn.Module):
    def __init__(self, n_kelas=7, dropout=0.4):
        super().__init__()
        self.backbone = InceptionResnetV1(pretrained=None, classify=False)
        self.head = nn.Sequential(
            nn.Dropout(dropout),
            nn.Linear(1792, 512),
            nn.BatchNorm1d(512),
            nn.ReLU(inplace=True),
            nn.Dropout(dropout / 2),
            nn.Linear(512, n_kelas),
        )

    def forward(self, x, return_fmap=False):
        b = self.backbone
        x = b.conv2d_1a(x)
        x = b.conv2d_2a(x)
        x = b.conv2d_2b(x)
        x = b.maxpool_3a(x)
        x = b.conv2d_3b(x)
        x = b.conv2d_4a(x)
        x = b.conv2d_4b(x)
        x = b.repeat_1(x)
        fmap = x  # Grad-CAM hook point (256, 13, 13 for input 128)
        x = b.mixed_6a(x)
        x = b.repeat_2(x)
        x = b.mixed_7a(x)
        x = b.repeat_3(x)
        x = b.block8(x)
        x = b.avgpool_1a(x)
        x = torch.flatten(x, 1)
        logits = self.head(x)
        if return_fmap:
            return logits, fmap
        return logits


# ── Transform (tf_eval dari notebook) ──────────────────────────────────────
tf_eval = transforms.Compose([
    transforms.Grayscale(num_output_channels=3),
    transforms.ToTensor(),
    transforms.Normalize([0.5, 0.5, 0.5], [0.5, 0.5, 0.5]),
])

# ── Face Detection ──────────────────────────────────────────────────────────
face_cascade = cv2.CascadeClassifier(
    cv2.data.haarcascades + "haarcascade_frontalface_default.xml"
)


def siapkan_wajah(img_bgr):
    """Detect & crop face. Fallback to full image if no face found."""
    gray = cv2.cvtColor(img_bgr, cv2.COLOR_BGR2GRAY)
    faces = face_cascade.detectMultiScale(
        gray, scaleFactor=1.1, minNeighbors=5, minSize=(40, 40)
    )
    face_found = len(faces) > 0
    if face_found:
        x, y, w, h = max(faces, key=lambda r: r[2] * r[3])
        margin = int(0.1 * w)
        x0 = max(x - margin, 0)
        y0 = max(y - margin, 0)
        x1 = min(x + w + margin, gray.shape[1])
        y1 = min(y + h + margin, gray.shape[0])
        crop = gray[y0:y1, x0:x1]
        bbox = [int(x0), int(y0), int(x1 - x0), int(y1 - y0)]
    else:
        crop = gray
        bbox = None
    crop = cv2.resize(crop, (IMG_SIZE, IMG_SIZE), interpolation=cv2.INTER_AREA)
    return crop, face_found, bbox


def hitung_gradcam(model, x_tensor):
    """Compute Grad-CAM — identical to notebook's hitung_gradcam."""
    model.eval()
    x_tensor = x_tensor.to(DEVICE)
    with torch.enable_grad():
        logits, fmap = model(x_tensor, return_fmap=True)
        probs = F.softmax(logits, dim=1)
        target = logits.argmax(1)
        skor = logits.gather(1, target.view(-1, 1)).sum()
        grads = torch.autograd.grad(skor, fmap)[0]
    weight = grads.mean(dim=(2, 3), keepdim=True)
    cam = F.relu((weight * fmap).sum(dim=1))
    cam = cam / (cam.amax(dim=(1, 2), keepdim=True) + 1e-8)
    return cam.detach().cpu().numpy(), target.detach().cpu().numpy(), probs.detach().cpu().numpy()


def tumpuk_heatmap(gray_01, cam, alpha=0.45):
    """Overlay Grad-CAM heatmap on grayscale image."""
    h, w = gray_01.shape
    cam_up = cv2.resize(cam, (w, h), interpolation=cv2.INTER_CUBIC)
    cam_up = np.clip(cam_up, 0, 1)
    heat = cv2.applyColorMap(np.uint8(255 * cam_up), cv2.COLORMAP_JET)
    heat = cv2.cvtColor(heat, cv2.COLOR_BGR2RGB) / 255.0
    base = np.stack([gray_01] * 3, axis=-1)
    return np.clip((1 - alpha) * base + alpha * heat, 0, 1)


def array_to_base64(arr_01):
    """Convert float32 HxWx3 array (0..1) to base64 PNG string."""
    img = Image.fromarray((arr_01 * 255).astype(np.uint8))
    buf = io.BytesIO()
    img.save(buf, format="PNG")
    return base64.b64encode(buf.getvalue()).decode()


# ── Load Model ─────────────────────────────────────────────────────────────
model = None

def load_model():
    global model
    if not os.path.exists(MODEL_PATH):
        raise FileNotFoundError(
            f"Model tidak ditemukan di: {MODEL_PATH}\n"
            "Copy hasil/model_terbaik.pt ke python-api/model/"
        )
    logger.info(f"Loading model dari {MODEL_PATH} → {DEVICE}")
    m = FaceNetEmosi(n_kelas=len(CLASS_NAMES)).to(DEVICE)

    state = torch.load(MODEL_PATH, map_location=DEVICE, weights_only=True)
    if isinstance(state, dict) and "state_dict" in state:
        state = state["state_dict"]

    # buang sisa layer logits VGGFace2 (tidak dipakai di forward)
    state = {k: v for k, v in state.items() if not k.startswith("backbone.logits.")}

    hasil = m.load_state_dict(state, strict=False)
    if hasil.missing_keys:
        raise RuntimeError(f"Key hilang, arsitektur beda: {hasil.missing_keys}")
    if hasil.unexpected_keys:
        logger.warning(f"Key tidak terpakai: {hasil.unexpected_keys}")

    m.eval()
    model = m
    logger.info("Model berhasil dimuat.")


# ── Routes ─────────────────────────────────────────────────────────────────

@app.route("/health", methods=["GET"])
def health():
    return jsonify({"status": "ok", "device": str(DEVICE), "model_loaded": model is not None})


@app.route("/predict", methods=["POST"])
def predict():
    """
    Expects JSON: { "image": "<base64 encoded image>" }
    Returns JSON: {
        "emotion": str,
        "emoji": str,
        "confidence": float,
        "probabilities": { class: prob },
        "gradcam_base64": str,   # heatmap overlay PNG
        "face_found": bool,
        "bbox": [x,y,w,h] | null
    }
    """
    if model is None:
        return jsonify({"error": "Model belum dimuat"}), 503

    data = request.get_json(force=True)
    if not data or "image" not in data:
        return jsonify({"error": "Field 'image' (base64) diperlukan"}), 400

    try:
        # Decode base64 → numpy BGR
        img_bytes = base64.b64decode(data["image"])
        np_arr = np.frombuffer(img_bytes, np.uint8)
        img_bgr = cv2.imdecode(np_arr, cv2.IMREAD_COLOR)
        if img_bgr is None:
            return jsonify({"error": "Gambar tidak valid / tidak bisa didekode"}), 400

        # Face detection + crop
        crop_gray, face_found, bbox = siapkan_wajah(img_bgr)

        # Prepare tensor
        pil_img = Image.fromarray(crop_gray)
        x_tensor = tf_eval(pil_img).unsqueeze(0)

        # Inference + Grad-CAM
        cam, pred_idx, probs = hitung_gradcam(model, x_tensor)

        # Build heatmap overlay
        gray_01 = crop_gray / 255.0
        overlay = tumpuk_heatmap(gray_01, cam[0])
        gradcam_b64 = array_to_base64(overlay)

        emotion = CLASS_NAMES[pred_idx[0]]
        confidence = float(probs[0, pred_idx[0]])
        prob_dict = {CLASS_NAMES[i]: round(float(probs[0, i]), 4) for i in range(len(CLASS_NAMES))}

        return jsonify({
            "emotion": emotion,
            "emoji": EMOJI_MAP[emotion],
            "confidence": round(confidence * 100, 2),
            "probabilities": prob_dict,
            "gradcam_base64": gradcam_b64,
            "face_found": face_found,
            "bbox": bbox,
        })

    except Exception as e:
        logger.exception("Predict error")
        return jsonify({"error": str(e)}), 500


# ── Entry Point ─────────────────────────────────────────────────────────────
if __name__ == "__main__":
    load_model()
    app.run(host="0.0.0.0", port=5000, debug=False)
