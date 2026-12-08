<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use App\Livewire\FileUploader;
use Illuminate\Http\UploadedFile;
use function Pest\Livewire\livewire;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('s3');
});

it('can upload a file', function () {
    $file = UploadedFile::fake()->image('files/logo.jpg');

    livewire(FileUploader::class)
        ->set('files', $file)
        ->assertDispatched('file-uploaded')
        ->assertHasNoErrors();

    $file_name = now()->timestamp . '_logo.jpg';

    Storage::disk('s3')->assertExists("files/{$file_name}");
});

it('can format file size', function () {
    $file = UploadedFile::fake()->image('files/logo.jpg');

    livewire(FileUploader::class)
        ->call('formatFileSize', $file->getSize())
        ->assertHasNoErrors();
});

it('can upload and remove a file', function () {
    $file = UploadedFile::fake()->image('files/logo.jpg');

    $file_name = now()->timestamp . '_logo.jpg';

    $component = livewire(FileUploader::class)->set('files', $file);

    Storage::disk('s3')->assertExists("files/{$file_name}");

    $component
        ->call('removeFile', $component->get('uploaded_files')->first()['id'])
        ->assertDispatched('file-deleted')
        ->assertHasNoErrors();

    Storage::disk('s3')->assertMissing("files/{$file_name}");
});

it('cannot remove a file it is not showing', function () {
    Storage::disk('s3')->put('files/someone-elses.jpg', 'contents');

    livewire(FileUploader::class)
        ->call('removeFile', Str::uuid()->toString())
        ->assertNotDispatched('file-deleted');

    Storage::disk('s3')->assertExists('files/someone-elses.jpg');
});

it('cannot have its storage folder or file list changed from the browser', function (string $property, mixed $value) {
    livewire(FileUploader::class)->set($property, $value);
})->with([
    's3_path' => ['s3_path', 'avatars'],
    'uploaded_files' => ['uploaded_files', [['id' => 'x', 'name' => '../avatars/a.jpg']]],
])->throws(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);

it('can pass in a file', function () {
    $file = UploadedFile::fake()->image('files/logo.jpg');

    $uuid = Str::uuid()->toString();

    livewire(FileUploader::class, [
        'files' => [
            [
                'id' => $uuid,
                'name' => 'logo.jpg',
                'original_name' => 'logo.jpg',
                'size' => $file->getSize(),
            ],
        ],
    ])
        ->assertSet('uploaded_files', collect([
            [
                'id' => $uuid,
                'name' => 'logo.jpg',
                'original_name' => 'logo.jpg',
                'size' => $file->getSize(),
            ],
        ]))
        ->assertHasNoErrors();
});

test('component can render', function () {
    livewire(FileUploader::class)
        ->assertHasNoErrors();
});
