<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class EmotionController extends Controller
{
    /**
     * URL Flask inference API (dari .env → PYTHON_API_URL)
     */
    private string $apiUrl;

    public function __construct()
    {
        $this->apiUrl = rtrim(config('services.python_api.url', 'http://localhost:5000'), '/');
    }

    // ── Pages ────────────────────────────────────────────────────────────

    /**
     * Halaman utama real-time webcam detection
     */
    public function index()
    {
        return view('emotion.index');
    }

    /**
     * Halaman upload gambar
     */
    public function upload()
    {
        return view('emotion.upload');
    }

    // ── API Endpoints ─────────────────────────────────────────────────────

    /**
     * Terima frame base64 dari webcam JS, teruskan ke Python API
     * POST /emotion/predict
     * Body JSON: { "image": "<base64>" }
     */
    public function predict(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|string',
        ]);

        $imageData = $request->input('image');

        // Hapus header data URL jika ada (data:image/jpeg;base64,...)
        if (str_contains($imageData, ',')) {
            $imageData = explode(',', $imageData, 2)[1];
        }

        try {
            $response = Http::timeout(15)
                ->post("{$this->apiUrl}/predict", [
                    'image' => $imageData,
                ]);

            if ($response->failed()) {
                Log::error('Python API error', [
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);
                return response()->json([
                    'error' => 'Inference API gagal: ' . $response->status(),
                ], 502);
            }

            return response()->json($response->json());

        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            Log::error('Python API tidak bisa diakses', ['message' => $e->getMessage()]);
            return response()->json([
                'error' => 'Inference server tidak bisa diakses. Pastikan Python API berjalan.',
            ], 503);
        } catch (\Throwable $e) {
            Log::error('Predict error', ['message' => $e->getMessage()]);
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Upload gambar file, kirim ke Python API
     * POST /emotion/upload-predict
     */
    public function uploadPredict(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|image|mimes:jpeg,png,jpg,gif|max:5120',
        ]);

        $file     = $request->file('image');
        $contents = file_get_contents($file->getRealPath());
        $base64   = base64_encode($contents);

        try {
            $response = Http::timeout(20)
                ->post("{$this->apiUrl}/predict", [
                    'image' => $base64,
                ]);

            if ($response->failed()) {
                return response()->json([
                    'error' => 'Inference API gagal: ' . $response->status(),
                ], 502);
            }

            return response()->json($response->json());

        } catch (\Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Health check ke Python API
     * GET /emotion/health
     */
    public function health(): JsonResponse
    {
        try {
            $response = Http::timeout(5)->get("{$this->apiUrl}/health");
            return response()->json($response->json());
        } catch (\Throwable $e) {
            return response()->json(['status' => 'unreachable', 'error' => $e->getMessage()], 503);
        }
    }
}
