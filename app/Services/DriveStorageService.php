<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use ZipArchive;

class DriveStorageService
{
    public const MAX_FILE_SIZE_BYTES = 10 * 1024 * 1024; // 10 MB

    private const PREVIEWABLE_EXTENSIONS = [
        'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp',
        'pdf',
        'txt', 'csv', 'json', 'md', 'log',
    ];

    public function getRootPath(): string
    {
        $configuredRoot = config('filesystems.disks.drive.root', storage_path('app/drive'));

        if (!is_dir($configuredRoot) && !@mkdir($configuredRoot, 0755, true) && !is_dir($configuredRoot)) {
            throw new RuntimeException('Gagal membuat direktori penyimpanan Drive.');
        }

        $realRoot = realpath($configuredRoot);
        if ($realRoot === false) {
            throw new RuntimeException('Direktori penyimpanan Drive tidak dapat diakses.');
        }

        return $realRoot;
    }

    public function normalizeRelativePath(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '' || $path === '/' || $path === '\\') {
            return '';
        }

        if (str_contains($path, "\0")) {
            throw new InvalidArgumentException('Path tidak valid.');
        }

        $normalized = str_replace('\\', '/', $path);
        $normalized = trim($normalized, '/');

        if ($normalized === '') {
            return '';
        }

        $segments = explode('/', $normalized);
        $cleanSegments = [];

        foreach ($segments as $segment) {
            $segment = trim($segment);
            if ($segment === '' || $segment === '.' || $segment === '..') {
                throw new InvalidArgumentException('Path tidak valid atau mengandung navigasi terlarang.');
            }

            if (preg_match('/[<>:"|?*\x00-\x1F]/', $segment)) {
                throw new InvalidArgumentException('Path mengandung karakter yang tidak diizinkan.');
            }

            $cleanSegments[] = $segment;
        }

        return implode('/', $cleanSegments);
    }

    public function sanitizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            throw new InvalidArgumentException('Nama tidak boleh kosong.');
        }

        if (str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, "\0")) {
            throw new InvalidArgumentException('Nama tidak boleh mengandung karakter "/" atau "\\".');
        }

        if (preg_match('/[<>:"|?*\x00-\x1F]/', $name)) {
            throw new InvalidArgumentException('Nama mengandung karakter yang tidak diizinkan (< > : " | ? *).');
        }

        if (mb_strlen($name) > 200) {
            throw new InvalidArgumentException('Nama terlalu panjang (maksimal 200 karakter).');
        }

        return $name;
    }

    /**
     * @return array{full: string, relative: string}
     */
    public function resolveSafePath(?string $relativePath, bool $mustExist = true): array
    {
        $root = $this->getRootPath();
        $relative = $this->normalizeRelativePath($relativePath);

        if ($relative === '') {
            return ['full' => $root, 'relative' => ''];
        }

        $full = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);

        if ($mustExist) {
            $real = realpath($full);
            if ($real === false || !$this->isWithinRoot($real, $root)) {
                throw new InvalidArgumentException('File atau folder tidak ditemukan.');
            }

            return ['full' => $real, 'relative' => $relative];
        }

        $parentDir = dirname($full);
        if (file_exists($parentDir)) {
            $realParent = realpath($parentDir);
            if ($realParent === false || !$this->isWithinRoot($realParent, $root)) {
                throw new InvalidArgumentException('Direktori tujuan tidak valid.');
            }
        }

        return ['full' => $full, 'relative' => $relative];
    }

    public function listDirectory(
        string $relativePath = '',
        string $search = '',
        string $sort = 'name',
        string $dir = 'asc'
    ): array {
        $resolved = $this->resolveSafePath($relativePath, true);

        if (!is_dir($resolved['full'])) {
            throw new InvalidArgumentException('Path bukan merupakan direktori.');
        }

        $searchNeedle = mb_strtolower(trim($search));
        $entries = @scandir($resolved['full']);
        if ($entries === false) {
            throw new RuntimeException('Gagal membaca isi direktori.');
        }

        $folders = [];
        $files = [];
        $totalSize = 0;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            if ($searchNeedle !== '' && !str_contains(mb_strtolower($entry), $searchNeedle)) {
                continue;
            }

            $entryFull = $resolved['full'] . DIRECTORY_SEPARATOR . $entry;
            $entryRel = $resolved['relative'] === '' ? $entry : $resolved['relative'] . '/' . $entry;
            $isDir = is_dir($entryFull);
            $mtime = @filemtime($entryFull) ?: time();

            if ($isDir) {
                $childCount = $this->countDirectChildren($entryFull);
                $folders[] = [
                    'name' => $entry,
                    'path' => $entryRel,
                    'type' => 'folder',
                    'extension' => null,
                    'mime' => 'inode/directory',
                    'size' => 0,
                    'size_formatted' => $childCount . ' item',
                    'child_count' => $childCount,
                    'modified_at' => $mtime,
                    'modified_formatted' => date('d M Y, H:i', $mtime),
                    'previewable' => false,
                ];
            } else {
                $size = @filesize($entryFull) ?: 0;
                $totalSize += $size;
                $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                $mime = $this->detectMimeType($entryFull, $ext);

                $files[] = [
                    'name' => $entry,
                    'path' => $entryRel,
                    'type' => 'file',
                    'extension' => $ext,
                    'mime' => $mime,
                    'size' => $size,
                    'size_formatted' => $this->formatBytes($size),
                    'child_count' => 0,
                    'modified_at' => $mtime,
                    'modified_formatted' => date('d M Y, H:i', $mtime),
                    'previewable' => in_array($ext, self::PREVIEWABLE_EXTENSIONS, true),
                ];
            }
        }

        $sortField = in_array($sort, ['name', 'modified', 'size'], true) ? $sort : 'name';
        $direction = strtolower($dir) === 'desc' ? -1 : 1;

        $comparator = function (array $a, array $b) use ($sortField, $direction): int {
            $cmp = match ($sortField) {
                'modified' => $a['modified_at'] <=> $b['modified_at'],
                'size' => $a['size'] <=> $b['size'],
                default => strnatcasecmp($a['name'], $b['name']),
            };

            if ($cmp === 0) {
                $cmp = strnatcasecmp($a['name'], $b['name']);
            }

            return $cmp * $direction;
        };

        usort($folders, $comparator);
        usort($files, $comparator);

        return [
            'current_path' => $resolved['relative'],
            'breadcrumbs' => $this->buildBreadcrumbs($resolved['relative']),
            'items' => array_merge($folders, $files),
            'summary' => [
                'folder_count' => count($folders),
                'file_count' => count($files),
                'total_size' => $totalSize,
                'total_size_formatted' => $this->formatBytes($totalSize),
                'max_file_size_bytes' => self::MAX_FILE_SIZE_BYTES,
                'max_file_size_formatted' => $this->formatBytes(self::MAX_FILE_SIZE_BYTES),
            ],
        ];
    }

    public function createFolder(string $parentPath, string $name): array
    {
        $cleanName = $this->sanitizeName($name);
        $parent = $this->resolveSafePath($parentPath, true);

        if (!is_dir($parent['full'])) {
            throw new InvalidArgumentException('Folder induk tidak ditemukan.');
        }

        $newRelative = $parent['relative'] === '' ? $cleanName : $parent['relative'] . '/' . $cleanName;
        $target = $this->resolveSafePath($newRelative, false);

        if (file_exists($target['full'])) {
            throw new InvalidArgumentException('Folder atau file dengan nama tersebut sudah ada.');
        }

        if (!@mkdir($target['full'], 0755, false)) {
            throw new RuntimeException('Gagal membuat folder baru.');
        }

        return [
            'name' => $cleanName,
            'path' => $target['relative'],
        ];
    }

    /**
     * @param  array<int, UploadedFile>  $uploadedFiles
     * @return array{uploaded: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>}
     */
    public function uploadFiles(string $targetPath, array $uploadedFiles, bool $extractZip = true): array
    {
        $target = $this->resolveSafePath($targetPath, true);
        if (!is_dir($target['full'])) {
            throw new InvalidArgumentException('Direktori tujuan tidak ditemukan.');
        }

        $uploaded = [];
        $rejected = [];

        foreach ($uploadedFiles as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }

            $originalName = $file->getClientOriginalName();

            if (!$file->isValid()) {
                $rejected[] = [
                    'name' => $originalName,
                    'reason' => 'Upload file gagal: ' . $file->getErrorMessage(),
                ];
                continue;
            }

            try {
                $safeName = $this->sanitizeUploadedFilename($originalName);
            } catch (InvalidArgumentException $e) {
                $rejected[] = [
                    'name' => $originalName,
                    'reason' => $e->getMessage(),
                ];
                continue;
            }

            $ext = strtolower(pathinfo($safeName, PATHINFO_EXTENSION));

            if ($extractZip && $ext === 'zip') {
                $zipResult = $this->extractZipArchive($file->getRealPath(), $originalName, $target['full'], $target['relative']);
                $uploaded = array_merge($uploaded, $zipResult['uploaded']);
                $rejected = array_merge($rejected, $zipResult['rejected']);
                continue;
            }

            $fileSize = (int) $file->getSize();
            if ($fileSize > self::MAX_FILE_SIZE_BYTES) {
                $rejected[] = [
                    'name' => $originalName,
                    'reason' => 'Ukuran file (' . $this->formatBytes($fileSize) . ') melebihi batas maksimal 10 MB.',
                ];
                continue;
            }

            $finalName = $this->generateUniqueFilename($target['full'], $safeName);
            $destFull = $target['full'] . DIRECTORY_SEPARATOR . $finalName;

            if (!@copy($file->getRealPath(), $destFull)) {
                $rejected[] = [
                    'name' => $originalName,
                    'reason' => 'Gagal menyimpan file ke direktori penyimpanan.',
                ];
                continue;
            }

            $uploaded[] = [
                'name' => $finalName,
                'path' => $target['relative'] === '' ? $finalName : $target['relative'] . '/' . $finalName,
                'size' => $fileSize,
                'size_formatted' => $this->formatBytes($fileSize),
            ];
        }

        return [
            'uploaded' => $uploaded,
            'rejected' => $rejected,
        ];
    }

    public function renameItem(string $relativePath, string $newName): array
    {
        $source = $this->resolveSafePath($relativePath, true);
        if ($source['relative'] === '') {
            throw new InvalidArgumentException('Folder utama tidak dapat diubah namanya.');
        }

        $cleanName = $this->sanitizeName($newName);
        $parentRel = dirname($source['relative']);
        $parentRel = ($parentRel === '.' || $parentRel === DIRECTORY_SEPARATOR) ? '' : str_replace('\\', '/', $parentRel);
        $destRel = $parentRel === '' ? $cleanName : $parentRel . '/' . $cleanName;

        if ($destRel === $source['relative']) {
            return ['name' => $cleanName, 'path' => $destRel];
        }

        $dest = $this->resolveSafePath($destRel, false);

        if (file_exists($dest['full']) && strtolower($source['full']) !== strtolower($dest['full'])) {
            throw new InvalidArgumentException('Nama "' . $cleanName . '" sudah digunakan di folder ini.');
        }

        if (!@rename($source['full'], $dest['full'])) {
            throw new RuntimeException('Gagal mengubah nama item.');
        }

        return [
            'name' => $cleanName,
            'path' => $dest['relative'],
        ];
    }

    public function moveItem(string $sourcePath, string $destinationFolder): array
    {
        $source = $this->resolveSafePath($sourcePath, true);
        if ($source['relative'] === '') {
            throw new InvalidArgumentException('Folder utama tidak dapat dipindahkan.');
        }

        $destDir = $this->resolveSafePath($destinationFolder, true);
        if (!is_dir($destDir['full'])) {
            throw new InvalidArgumentException('Folder tujuan tidak valid.');
        }

        if (is_dir($source['full'])) {
            if (
                $destDir['relative'] === $source['relative'] ||
                str_starts_with($destDir['relative'] . '/', $source['relative'] . '/')
            ) {
                throw new InvalidArgumentException('Tidak dapat memindahkan folder ke dalam dirinya sendiri.');
            }
        }

        $itemName = basename($source['full']);
        $newRelative = $destDir['relative'] === '' ? $itemName : $destDir['relative'] . '/' . $itemName;

        if ($newRelative === $source['relative']) {
            return ['name' => $itemName, 'path' => $newRelative];
        }

        $dest = $this->resolveSafePath($newRelative, false);
        if (file_exists($dest['full'])) {
            throw new InvalidArgumentException('Item dengan nama "' . $itemName . '" sudah ada di folder tujuan.');
        }

        if (!@rename($source['full'], $dest['full'])) {
            throw new RuntimeException('Gagal memindahkan item.');
        }

        return [
            'name' => $itemName,
            'path' => $dest['relative'],
        ];
    }

    /**
     * @param  array<int, string>  $sourcePaths
     * @return array{moved: array<int, array<string, string>>, failed: array<int, array<string, string>>}
     */
    public function moveItems(array $sourcePaths, string $destinationFolder): array
    {
        $moved = [];
        $failed = [];

        foreach ($sourcePaths as $path) {
            try {
                $moved[] = $this->moveItem((string) $path, $destinationFolder);
            } catch (\Throwable $e) {
                $failed[] = [
                    'path' => (string) $path,
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'moved' => $moved,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<int, string>  $relativePaths
     * @return array{deleted: array<int, string>, failed: array<int, array<string, string>>}
     */
    public function deleteItems(array $relativePaths): array
    {
        $deleted = [];
        $failed = [];

        foreach ($relativePaths as $path) {
            try {
                $resolved = $this->resolveSafePath($path, true);
                if ($resolved['relative'] === '') {
                    throw new InvalidArgumentException('Folder utama tidak dapat dihapus.');
                }

                if (is_dir($resolved['full'])) {
                    $this->deleteDirectoryRecursive($resolved['full']);
                } else {
                    if (!@unlink($resolved['full'])) {
                        throw new RuntimeException('Gagal menghapus file.');
                    }
                }

                $deleted[] = $resolved['relative'];
            } catch (\Throwable $e) {
                $failed[] = [
                    'path' => (string) $path,
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return [
            'deleted' => $deleted,
            'failed' => $failed,
        ];
    }

    /**
     * @return array<int, array{path: string, label: string, depth: int}>
     */
    public function getFolderTree(): array
    {
        $root = $this->getRootPath();
        $folders = [
            ['path' => '', 'label' => 'Drive Utama', 'depth' => 0],
        ];

        $this->collectFoldersRecursive($root, '', 1, $folders);

        return $folders;
    }

    /**
     * @return array{full: string, name: string, mime: string, is_dir: bool}
     */
    public function resolveForDownload(string $relativePath): array
    {
        $resolved = $this->resolveSafePath($relativePath, true);
        if ($resolved['relative'] === '') {
            throw new InvalidArgumentException('Pilih file atau folder untuk diunduh.');
        }

        $name = basename($resolved['full']);
        $isDir = is_dir($resolved['full']);
        $ext = $isDir ? '' : strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return [
            'full' => $resolved['full'],
            'name' => $name,
            'mime' => $isDir ? 'application/zip' : $this->detectMimeType($resolved['full'], $ext),
            'is_dir' => $isDir,
        ];
    }

    /**
     * @return array{full: string, name: string, mime: string}
     */
    public function resolveForPreview(string $relativePath): array
    {
        $resolved = $this->resolveSafePath($relativePath, true);
        if ($resolved['relative'] === '' || is_dir($resolved['full'])) {
            throw new InvalidArgumentException('Item ini tidak dapat dipratinjau.');
        }

        $name = basename($resolved['full']);
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        if (!in_array($ext, self::PREVIEWABLE_EXTENSIONS, true)) {
            throw new InvalidArgumentException('Format file ini tidak mendukung pratinjau langsung.');
        }

        return [
            'full' => $resolved['full'],
            'name' => $name,
            'mime' => $this->detectMimeType($resolved['full'], $ext),
        ];
    }

    /**
     * @return array{zip_path: string, download_name: string}
     */
    public function createTempZipForFolder(string $relativePath): array
    {
        $resolved = $this->resolveSafePath($relativePath, true);
        if ($resolved['relative'] === '' || !is_dir($resolved['full'])) {
            throw new InvalidArgumentException('Folder tidak ditemukan.');
        }

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'sip_drive_');
        if ($tempFile === false) {
            throw new RuntimeException('Gagal membuat file ZIP sementara.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempFile, ZipArchive::OVERWRITE) !== true) {
            @unlink($tempFile);
            throw new RuntimeException('Gagal menginisialisasi arsip ZIP.');
        }

        $baseFolder = $resolved['full'];
        $baseName = basename($baseFolder);

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($baseFolder, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        $addedEntries = 0;
        foreach ($iterator as $item) {
            $itemPath = $item->getPathname();
            $localName = $baseName . '/' . str_replace('\\', '/', substr($itemPath, strlen($baseFolder) + 1));

            if ($item->isDir()) {
                $zip->addEmptyDir($localName);
                $addedEntries++;
            } else {
                $zip->addFile($itemPath, $localName);
                $addedEntries++;
            }
        }

        if ($addedEntries === 0) {
            $zip->addEmptyDir($baseName);
        }

        $zip->close();

        return [
            'zip_path' => $tempFile,
            'download_name' => $baseName . '.zip',
        ];
    }

    /**
     * @param  array<int, string>  $relativePaths
     * @return array{zip_path: string, download_name: string}
     */
    public function createTempZipForItems(array $relativePaths): array
    {
        if (empty($relativePaths)) {
            throw new InvalidArgumentException('Pilih minimal satu item untuk diunduh.');
        }

        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive tidak tersedia.');
        }

        $tempFile = tempnam(sys_get_temp_dir(), 'sip_drive_bulk_');
        if ($tempFile === false) {
            throw new RuntimeException('Gagal membuat file ZIP sementara.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tempFile, ZipArchive::OVERWRITE) !== true) {
            @unlink($tempFile);
            throw new RuntimeException('Gagal menginisialisasi arsip ZIP.');
        }

        $added = 0;

        foreach ($relativePaths as $relativePath) {
            $resolved = $this->resolveSafePath((string) $relativePath, true);
            if ($resolved['relative'] === '') {
                continue;
            }

            $full = $resolved['full'];
            $baseName = basename($full);

            if (is_dir($full)) {
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($full, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );

                $dirEntries = 0;
                foreach ($iterator as $item) {
                    $itemPath = $item->getPathname();
                    $localName = $baseName . '/' . str_replace('\\', '/', substr($itemPath, strlen($full) + 1));
                    if ($item->isDir()) {
                        $zip->addEmptyDir($localName);
                    } else {
                        $zip->addFile($itemPath, $localName);
                    }
                    $dirEntries++;
                    $added++;
                }

                if ($dirEntries === 0) {
                    $zip->addEmptyDir($baseName);
                    $added++;
                }
            } else {
                $zip->addFile($full, $baseName);
                $added++;
            }
        }

        $zip->close();

        if ($added === 0) {
            @unlink($tempFile);
            throw new InvalidArgumentException('Tidak ada item valid yang dapat diunduh.');
        }

        return [
            'zip_path' => $tempFile,
            'download_name' => 'drive-arsip-' . date('Ymd-His') . '.zip',
        ];
    }

    public function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        $value = $bytes / (1024 ** $power);

        return ($power === 0 ? (string) $bytes : number_format($value, 2)) . ' ' . $units[$power];
    }

    /**
     * @return array{uploaded: array<int, array<string, mixed>>, rejected: array<int, array<string, string>>}
     */
    private function extractZipArchive(string $zipRealPath, string $zipOriginalName, string $targetFull, string $targetRel): array
    {
        $uploaded = [];
        $rejected = [];

        if (!class_exists(ZipArchive::class)) {
            $rejected[] = [
                'name' => $zipOriginalName,
                'reason' => 'Ekstensi PHP ZipArchive tidak tersedia di server.',
            ];

            return ['uploaded' => $uploaded, 'rejected' => $rejected];
        }

        $zip = new ZipArchive();
        if ($zip->open($zipRealPath) !== true) {
            $rejected[] = [
                'name' => $zipOriginalName,
                'reason' => 'File ZIP rusak atau tidak dapat dibuka.',
            ];

            return ['uploaded' => $uploaded, 'rejected' => $rejected];
        }

        $root = $this->getRootPath();

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $rawName = $zip->getNameIndex($i);
            if ($rawName === false) {
                continue;
            }

            $entryName = str_replace('\\', '/', $rawName);

            // Skip macOS / Windows metadata junk
            if (
                $entryName === '' ||
                str_starts_with($entryName, '__MACOSX/') ||
                str_contains($entryName, '/__MACOSX/') ||
                basename($entryName) === '.DS_Store' ||
                basename($entryName) === 'Thumbs.db'
            ) {
                continue;
            }

            $isDirEntry = str_ends_with($entryName, '/');
            $trimmedEntry = trim($entryName, '/');

            if ($trimmedEntry === '') {
                continue;
            }

            // Zip Slip & illegal path guard
            if (
                str_starts_with($entryName, '/') ||
                preg_match('/^[a-zA-Z]:/', $entryName) ||
                str_contains($entryName, "\0")
            ) {
                $rejected[] = [
                    'name' => $entryName,
                    'reason' => 'Path di dalam ZIP tidak valid atau tidak aman (Zip Slip).',
                ];
                continue;
            }

            $segments = explode('/', $trimmedEntry);
            $validEntry = true;
            $cleanSegments = [];

            foreach ($segments as $seg) {
                $seg = trim($seg);
                if ($seg === '' || $seg === '.' || $seg === '..' || preg_match('/[<>:"|?*\x00-\x1F]/', $seg)) {
                    $validEntry = false;
                    break;
                }
                $cleanSegments[] = $seg;
            }

            if (!$validEntry) {
                $rejected[] = [
                    'name' => $entryName,
                    'reason' => 'Path di dalam ZIP mengandung segmen atau karakter yang tidak diizinkan.',
                ];
                continue;
            }

            $cleanRelSub = implode('/', $cleanSegments);
            $destFull = $targetFull . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRelSub);

            if ($isDirEntry) {
                if (!is_dir($destFull)) {
                    @mkdir($destFull, 0755, true);
                }
                continue;
            }

            $stat = $zip->statIndex($i);
            $declaredSize = is_array($stat) && isset($stat['size']) ? (int) $stat['size'] : 0;

            if ($declaredSize > self::MAX_FILE_SIZE_BYTES) {
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Ukuran file di dalam ZIP (' . $this->formatBytes($declaredSize) . ') melebihi batas maksimal 10 MB.',
                ];
                continue;
            }

            $parentDir = dirname($destFull);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0755, true) && !is_dir($parentDir)) {
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Gagal membuat folder tujuan saat ekstraksi.',
                ];
                continue;
            }

            $realParent = realpath($parentDir);
            if ($realParent === false || !$this->isWithinRoot($realParent, $root)) {
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Direktori tujuan ekstraksi berada di luar area Drive.',
                ];
                continue;
            }

            $fileBase = basename($destFull);
            $uniqueName = $this->generateUniqueFilename($realParent, $fileBase);
            $finalFull = $realParent . DIRECTORY_SEPARATOR . $uniqueName;

            $stream = $zip->getStream($rawName);
            if ($stream === false) {
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Gagal membaca isi file dari arsip ZIP.',
                ];
                continue;
            }

            $out = @fopen($finalFull, 'wb');
            if ($out === false) {
                fclose($stream);
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Gagal menulis file hasil ekstraksi.',
                ];
                continue;
            }

            $bytesWritten = 0;
            $exceeded = false;

            while (!feof($stream)) {
                $chunk = fread($stream, 8192);
                if ($chunk === false) {
                    break;
                }

                $bytesWritten += strlen($chunk);
                if ($bytesWritten > self::MAX_FILE_SIZE_BYTES) {
                    $exceeded = true;
                    break;
                }

                fwrite($out, $chunk);
            }

            fclose($stream);
            fclose($out);

            if ($exceeded) {
                @unlink($finalFull);
                $rejected[] = [
                    'name' => $cleanRelSub,
                    'reason' => 'Ukuran file hasil ekstraksi melebihi batas maksimal 10 MB.',
                ];
                continue;
            }

            $cleanSegments[count($cleanSegments) - 1] = $uniqueName;
            $extractedRel = $targetRel === ''
                ? implode('/', $cleanSegments)
                : $targetRel . '/' . implode('/', $cleanSegments);

            $uploaded[] = [
                'name' => $uniqueName,
                'path' => $extractedRel,
                'size' => $bytesWritten,
                'size_formatted' => $this->formatBytes($bytesWritten),
            ];
        }

        $zip->close();

        return [
            'uploaded' => $uploaded,
            'rejected' => $rejected,
        ];
    }

    private function sanitizeUploadedFilename(string $filename): string
    {
        $filename = basename(str_replace('\\', '/', $filename));
        $filename = preg_replace('/[<>:"|?*\x00-\x1F]/', '_', $filename) ?? '';

        return $this->sanitizeName($filename);
    }

    private function generateUniqueFilename(string $dirFull, string $filename): string
    {
        if (!file_exists($dirFull . DIRECTORY_SEPARATOR . $filename)) {
            return $filename;
        }

        $info = pathinfo($filename);
        $base = $info['filename'] ?? $filename;
        $ext = isset($info['extension']) && $info['extension'] !== '' ? '.' . $info['extension'] : '';

        $counter = 1;
        do {
            $candidate = $base . ' (' . $counter . ')' . $ext;
            $counter++;
        } while (file_exists($dirFull . DIRECTORY_SEPARATOR . $candidate));

        return $candidate;
    }

    private function isWithinRoot(string $realPath, string $realRoot): bool
    {
        $normPath = rtrim(str_replace('\\', '/', $realPath), '/');
        $normRoot = rtrim(str_replace('\\', '/', $realRoot), '/');

        if (DIRECTORY_SEPARATOR === '\\') {
            $normPath = strtolower($normPath);
            $normRoot = strtolower($normRoot);
        }

        return $normPath === $normRoot || str_starts_with($normPath, $normRoot . '/');
    }

    private function countDirectChildren(string $dirFull): int
    {
        $entries = @scandir($dirFull);
        if ($entries === false) {
            return 0;
        }

        return max(0, count($entries) - 2);
    }

    private function buildBreadcrumbs(string $relativePath): array
    {
        $crumbs = [
            ['name' => 'Drive Utama', 'path' => ''],
        ];

        if ($relativePath === '') {
            return $crumbs;
        }

        $acc = [];
        foreach (explode('/', $relativePath) as $segment) {
            $acc[] = $segment;
            $crumbs[] = [
                'name' => $segment,
                'path' => implode('/', $acc),
            ];
        }

        return $crumbs;
    }

    private function deleteDirectoryRecursive(string $dirFull): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dirFull, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                if (!@rmdir($item->getPathname())) {
                    throw new RuntimeException('Gagal menghapus subfolder.');
                }
            } else {
                if (!@unlink($item->getPathname())) {
                    throw new RuntimeException('Gagal menghapus file di dalam folder.');
                }
            }
        }

        if (!@rmdir($dirFull)) {
            throw new RuntimeException('Gagal menghapus folder.');
        }
    }

    /**
     * @param  array<int, array{path: string, label: string, depth: int}>  $folders
     */
    private function collectFoldersRecursive(string $dirFull, string $relativePrefix, int $depth, array &$folders): void
    {
        $entries = @scandir($dirFull);
        if ($entries === false) {
            return;
        }

        $subDirs = [];
        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $entryFull = $dirFull . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($entryFull)) {
                $subDirs[] = $entry;
            }
        }

        natcasesort($subDirs);

        foreach ($subDirs as $sub) {
            $rel = $relativePrefix === '' ? $sub : $relativePrefix . '/' . $sub;
            $folders[] = [
                'path' => $rel,
                'label' => $sub,
                'depth' => $depth,
            ];
            $this->collectFoldersRecursive($dirFull . DIRECTORY_SEPARATOR . $sub, $rel, $depth + 1, $folders);
        }
    }

    private function detectMimeType(string $fullPath, string $ext): string
    {
        $map = [
            'pdf' => 'application/pdf',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'bmp' => 'image/bmp',
            'txt' => 'text/plain; charset=UTF-8',
            'csv' => 'text/plain; charset=UTF-8',
            'json' => 'application/json',
            'md' => 'text/plain; charset=UTF-8',
            'log' => 'text/plain; charset=UTF-8',
            'zip' => 'application/zip',
        ];

        if (isset($map[$ext])) {
            return $map[$ext];
        }

        if (function_exists('mime_content_type')) {
            $detected = @mime_content_type($fullPath);
            if (is_string($detected) && $detected !== '') {
                return $detected;
            }
        }

        return 'application/octet-stream';
    }
}
