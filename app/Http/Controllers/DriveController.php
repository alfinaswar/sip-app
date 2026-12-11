<?php

namespace App\Http\Controllers;

use App\Services\DriveStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DriveController extends Controller
{
    public function __construct(private readonly DriveStorageService $drive)
    {
        $this->middleware('auth');
    }

    public function index()
    {
        return view('drive.index', [
            'maxFileSizeBytes' => DriveStorageService::MAX_FILE_SIZE_BYTES,
            'maxFileSizeMb' => 10,
        ]);
    }

    public function list(Request $request): JsonResponse
    {
        try {
            $data = $this->drive->listDirectory(
                (string) $request->query('path', ''),
                (string) $request->query('search', ''),
                (string) $request->query('sort', 'name'),
                (string) $request->query('dir', 'asc')
            );

            return response()->json($data);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function folders(): JsonResponse
    {
        return response()->json([
            'folders' => $this->drive->getFolderTree(),
        ]);
    }

    public function createFolder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'path' => ['nullable', 'string'],
            'name' => ['required', 'string', 'max:200'],
        ]);

        try {
            $created = $this->drive->createFolder(
                (string) ($validated['path'] ?? ''),
                $validated['name']
            );

            return response()->json([
                'message' => 'Folder "' . $created['name'] . '" berhasil dibuat.',
                'folder' => $created,
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function upload(Request $request): JsonResponse
    {
        $request->validate([
            'path' => ['nullable', 'string'],
            'extract_zip' => ['nullable', 'boolean'],
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file'],
        ], [
            'files.required' => 'Pilih minimal satu file untuk diunggah.',
            'files.*.file' => 'Item yang diunggah harus berupa file yang valid.',
        ]);

        $targetPath = (string) $request->input('path', '');
        $extractZip = $request->boolean('extract_zip', true);
        $files = $request->file('files', []);

        try {
            $result = $this->drive->uploadFiles($targetPath, $files, $extractZip);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $uploadedCount = count($result['uploaded']);
        $rejectedCount = count($result['rejected']);

        if ($uploadedCount === 0 && $rejectedCount > 0) {
            return response()->json([
                'message' => 'Semua file ditolak. Periksa kembali ukuran maksimal 10 MB per file atau isi arsip ZIP.',
                'uploaded' => $result['uploaded'],
                'rejected' => $result['rejected'],
            ], 422);
        }

        $message = $rejectedCount > 0
            ? "{$uploadedCount} file berhasil diunggah, {$rejectedCount} file ditolak."
            : "{$uploadedCount} file berhasil diunggah.";

        return response()->json([
            'message' => $message,
            'uploaded' => $result['uploaded'],
            'rejected' => $result['rejected'],
        ]);
    }

    public function rename(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'path' => ['required', 'string'],
            'new_name' => ['required', 'string', 'max:200'],
        ]);

        try {
            $renamed = $this->drive->renameItem($validated['path'], $validated['new_name']);

            return response()->json([
                'message' => 'Berhasil diubah menjadi "' . $renamed['name'] . '".',
                'item' => $renamed,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function move(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'path' => ['required_without:paths', 'string'],
            'paths' => ['required_without:path', 'array', 'min:1'],
            'paths.*' => ['required', 'string'],
            'destination' => ['nullable', 'string'],
        ]);

        $destination = (string) ($validated['destination'] ?? '');

        if (!empty($validated['paths'])) {
            $result = $this->drive->moveItems($validated['paths'], $destination);
            $movedCount = count($result['moved']);
            $failedCount = count($result['failed']);

            if ($movedCount === 0 && $failedCount > 0) {
                return response()->json([
                    'message' => $result['failed'][0]['reason'] ?? 'Gagal memindahkan item.',
                    'moved' => $result['moved'],
                    'failed' => $result['failed'],
                ], 422);
            }

            $message = $failedCount > 0
                ? "{$movedCount} item berhasil dipindahkan, {$failedCount} item gagal dipindahkan."
                : "{$movedCount} item berhasil dipindahkan.";

            return response()->json([
                'message' => $message,
                'moved' => $result['moved'],
                'failed' => $result['failed'],
            ]);
        }

        try {
            $moved = $this->drive->moveItem($validated['path'], $destination);

            return response()->json([
                'message' => '"' . $moved['name'] . '" berhasil dipindahkan.',
                'item' => $moved,
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function delete(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'paths' => ['required', 'array', 'min:1'],
            'paths.*' => ['required', 'string'],
        ]);

        $result = $this->drive->deleteItems($validated['paths']);
        $deletedCount = count($result['deleted']);
        $failedCount = count($result['failed']);

        if ($deletedCount === 0 && $failedCount > 0) {
            return response()->json([
                'message' => $result['failed'][0]['reason'] ?? 'Gagal menghapus item.',
                'deleted' => $result['deleted'],
                'failed' => $result['failed'],
            ], 422);
        }

        $message = $failedCount > 0
            ? "{$deletedCount} item dihapus, {$failedCount} item gagal dihapus."
            : "{$deletedCount} item berhasil dihapus.";

        return response()->json([
            'message' => $message,
            'deleted' => $result['deleted'],
            'failed' => $result['failed'],
        ]);
    }

    public function download(Request $request): BinaryFileResponse
    {
        $path = (string) $request->query('path', '');

        try {
            $item = $this->drive->resolveForDownload($path);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        if ($item['is_dir']) {
            $zip = $this->drive->createTempZipForFolder($path);

            return response()
                ->download($zip['zip_path'], $zip['download_name'], [
                    'Content-Type' => 'application/zip',
                ])
                ->deleteFileAfterSend(true);
        }

        return response()->download($item['full'], $item['name'], [
            'Content-Type' => $item['mime'],
        ]);
    }

    public function downloadBulk(Request $request): BinaryFileResponse
    {
        $validated = $request->validate([
            'paths' => ['required', 'array', 'min:1'],
            'paths.*' => ['required', 'string'],
        ]);

        $paths = $validated['paths'];

        if (count($paths) === 1) {
            try {
                $item = $this->drive->resolveForDownload($paths[0]);
                if (!$item['is_dir']) {
                    return response()->download($item['full'], $item['name'], [
                        'Content-Type' => $item['mime'],
                    ]);
                }
            } catch (InvalidArgumentException $e) {
                abort(404, $e->getMessage());
            }
        }

        try {
            $zip = $this->drive->createTempZipForItems($paths);
        } catch (InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }

        return response()
            ->download($zip['zip_path'], $zip['download_name'], [
                'Content-Type' => 'application/zip',
            ])
            ->deleteFileAfterSend(true);
    }

    public function preview(Request $request): BinaryFileResponse
    {
        $path = (string) $request->query('path', '');

        try {
            $item = $this->drive->resolveForPreview($path);
        } catch (InvalidArgumentException $e) {
            abort(404, $e->getMessage());
        }

        return response()->file($item['full'], [
            'Content-Type' => $item['mime'],
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
