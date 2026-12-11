<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DriveStorageService;
use Illuminate\Http\UploadedFile;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;
use ZipArchive;

class DriveManagerTest extends TestCase
{
    private string $tempDriveRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDriveRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sip_drive_test_' . uniqid('', true);
        mkdir($this->tempDriveRoot, 0755, true);
        config(['filesystems.disks.drive.root' => $this->tempDriveRoot]);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDriveRoot)) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->tempDriveRoot, RecursiveDirectoryIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($iterator as $item) {
                $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($this->tempDriveRoot);
        }

        parent::tearDown();
    }

    private function actingAsTestUser(): void
    {
        $user = new User([
            'name' => 'Test Drive User',
            'email' => 'drive-test@example.com',
        ]);
        $user->id = 999999;

        $this->actingAs($user);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('drive.index'))->assertRedirect(route('login'));
    }

    public function test_drive_page_renders_and_lists_folders_and_files(): void
    {
        $this->actingAsTestUser();

        mkdir($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Dokumen');
        file_put_contents($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'catatan.txt', 'Halo Drive');

        $this->get(route('drive.index'))
            ->assertStatus(200)
            ->assertSee('Drive Arsip')
            ->assertSee('10 MB');

        $resp = $this->getJson(route('drive.list'));
        $resp->assertOk()
            ->assertJsonPath('summary.folder_count', 1)
            ->assertJsonPath('summary.file_count', 1)
            ->assertJsonPath('items.0.name', 'Dokumen')
            ->assertJsonPath('items.0.type', 'folder')
            ->assertJsonPath('items.1.name', 'catatan.txt')
            ->assertJsonPath('items.1.type', 'file');
    }

    public function test_create_folder_rename_move_and_delete(): void
    {
        $this->actingAsTestUser();

        // Create two folders
        $this->postJson(route('drive.folder.create'), ['path' => '', 'name' => 'Arsip 2026'])
            ->assertStatus(201);
        $this->postJson(route('drive.folder.create'), ['path' => '', 'name' => 'Tujuan'])
            ->assertStatus(201);

        // Upload a file inside Arsip 2026
        $file = UploadedFile::fake()->createWithContent('surat.txt', 'isi surat');
        $this->postJson(route('drive.upload'), [
            'path' => 'Arsip 2026',
            'extract_zip' => false,
            'files' => [$file],
        ])->assertOk();

        // Rename file
        $this->patchJson(route('drive.rename'), [
            'path' => 'Arsip 2026/surat.txt',
            'new_name' => 'surat-resmi.txt',
        ])->assertOk()
            ->assertJsonPath('item.path', 'Arsip 2026/surat-resmi.txt');

        // Move file to Tujuan
        $this->patchJson(route('drive.move'), [
            'path' => 'Arsip 2026/surat-resmi.txt',
            'destination' => 'Tujuan',
        ])->assertOk()
            ->assertJsonPath('item.path', 'Tujuan/surat-resmi.txt');

        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Tujuan' . DIRECTORY_SEPARATOR . 'surat-resmi.txt');

        // Delete folder recursively
        $this->deleteJson(route('drive.delete'), [
            'paths' => ['Tujuan', 'Arsip 2026'],
        ])->assertOk()
            ->assertJsonCount(2, 'deleted');

        $this->assertDirectoryDoesNotExist($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Tujuan');
        $this->assertDirectoryDoesNotExist($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Arsip 2026');
    }

    public function test_multiple_upload_enforces_10mb_limit_per_file(): void
    {
        $this->actingAsTestUser();

        $okFile1 = UploadedFile::fake()->create('dokumen1.pdf', 100); // 100 KB
        $okFile2 = UploadedFile::fake()->create('dokumen2.txt', 512); // 512 KB
        $tooBigFile = UploadedFile::fake()->create('besar.pdf', 11 * 1024); // 11 MB

        $resp = $this->postJson(route('drive.upload'), [
            'path' => '',
            'extract_zip' => true,
            'files' => [$okFile1, $okFile2, $tooBigFile],
        ]);

        $resp->assertOk()
            ->assertJsonCount(2, 'uploaded')
            ->assertJsonCount(1, 'rejected');

        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'dokumen1.pdf');
        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'dokumen2.txt');
        $this->assertFileDoesNotExist($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'besar.pdf');
    }

    public function test_zip_upload_extracts_valid_files_and_rejects_oversized_and_zip_slip(): void
    {
        $this->actingAsTestUser();

        $zipPath = tempnam(sys_get_temp_dir(), 'test_zip_') . '.zip';
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true);

        // Valid nested file
        $zip->addFromString('folderA/valid.txt', 'konten aman');
        // Oversized file inside ZIP (> 10 MB uncompressed, compresses tiny!)
        $zip->addFromString('folderA/oversized.txt', str_repeat('A', DriveStorageService::MAX_FILE_SIZE_BYTES + 1024));
        // Zip Slip attempt
        $zip->addFromString('../../evil.txt', 'malicious');
        $zip->close();

        $uploadedZip = new UploadedFile($zipPath, 'arsip.zip', 'application/zip', null, true);

        $resp = $this->postJson(route('drive.upload'), [
            'path' => '',
            'extract_zip' => true,
            'files' => [$uploadedZip],
        ]);

        @unlink($zipPath);

        $resp->assertOk()
            ->assertJsonCount(1, 'uploaded')
            ->assertJsonCount(2, 'rejected');

        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'folderA' . DIRECTORY_SEPARATOR . 'valid.txt');
        $this->assertFileDoesNotExist($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'folderA' . DIRECTORY_SEPARATOR . 'oversized.txt');
        $this->assertFileDoesNotExist(dirname($this->tempDriveRoot, 2) . DIRECTORY_SEPARATOR . 'evil.txt');
    }

    public function test_path_traversal_is_blocked(): void
    {
        $this->actingAsTestUser();

        $this->getJson(route('drive.list', ['path' => '../']))->assertStatus(422);
        $this->postJson(route('drive.folder.create'), ['path' => '../../', 'name' => 'bad'])->assertStatus(422);
        $this->patchJson(route('drive.rename'), ['path' => '../secret', 'new_name' => 'x'])->assertStatus(422);
        $this->deleteJson(route('drive.delete'), ['paths' => ['../outside']])->assertStatus(422);
    }

    public function test_download_and_preview_work_for_valid_files(): void
    {
        $this->actingAsTestUser();

        file_put_contents($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'info.txt', 'Halo Pratinjau');

        $this->get(route('drive.preview', ['path' => 'info.txt']))
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get(route('drive.download', ['path' => 'info.txt']))
            ->assertOk()
            ->assertDownload('info.txt');
    }

    public function test_bulk_move_and_bulk_download_work(): void
    {
        $this->actingAsTestUser();

        mkdir($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Arsip');
        file_put_contents($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'a.txt', 'File A');
        file_put_contents($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'b.txt', 'File B');

        // Bulk download as ZIP
        $downloadResp = $this->post(route('drive.download.bulk'), [
            'paths' => ['a.txt', 'b.txt'],
        ]);
        $downloadResp->assertOk()
            ->assertHeader('Content-Type', 'application/zip');

        // Bulk move into Arsip
        $this->patchJson(route('drive.move'), [
            'paths' => ['a.txt', 'b.txt'],
            'destination' => 'Arsip',
        ])->assertOk()
            ->assertJsonCount(2, 'moved');

        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Arsip' . DIRECTORY_SEPARATOR . 'a.txt');
        $this->assertFileExists($this->tempDriveRoot . DIRECTORY_SEPARATOR . 'Arsip' . DIRECTORY_SEPARATOR . 'b.txt');
    }
}
