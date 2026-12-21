<?php

namespace Tests\Unit;

use App\Support\UploadedImageExtension;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class UploadedImageExtensionTest extends TestCase
{
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_extension_is_resolved_from_image_mime_instead_of_client_filename(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-test-');
        $this->temporaryFiles[] = $path;

        $image = imagecreatetruecolor(1, 1);
        imagepng($image, $path);
        imagedestroy($image);

        $file = new UploadedFile($path, 'evil.html', 'text/html', null, true);

        $this->assertSame('png', UploadedImageExtension::resolve($file));
    }

    public function test_non_image_disguised_with_image_extension_is_rejected(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'upload-test-');
        $this->temporaryFiles[] = $path;
        file_put_contents($path, '<html><script>alert(1)</script></html>');

        $file = new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true);

        $this->expectException(ValidationException::class);
        UploadedImageExtension::resolve($file);
    }
}
