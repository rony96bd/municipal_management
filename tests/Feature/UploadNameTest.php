<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UploadName;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Uploaded files are stored under an allowed extension only (a real image named `logo.php56` was stored as
 * `.php56` and could run as PHP on Apache/cPanel).
 */
class UploadNameTest extends TestCase
{
    use DatabaseTransactions;

    private function realPng(string $clientName): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'png');
        $image = imagecreatetruecolor(20, 10);
        imagepng($image, $path);

        return new UploadedFile($path, $clientName, 'image/png', null, true);
    }

    public function test_an_allowed_extension_is_kept(): void
    {
        $this->assertSame('png', UploadName::extension($this->realPng('logo.PNG'), UploadName::IMAGES));
        $this->assertSame('jpeg', UploadName::extension($this->realPng('photo.jpeg'), UploadName::IMAGES));
    }

    public function test_a_disallowed_extension_is_replaced_by_the_content_type(): void
    {
        foreach (['logo.php56', 'logo.php', 'logo.phtml', 'logo.phar', 'logo.txt', '.htaccess', 'logo'] as $name) {
            $this->assertSame('png', UploadName::extension($this->realPng($name), UploadName::IMAGES), $name);
        }
    }

    public function test_content_outside_the_allowlist_is_refused(): void
    {
        $this->expectException(ValidationException::class);

        UploadName::extension($this->realPng('notice.php56'), UploadName::DOCUMENTS);
    }

    public function test_a_file_name_keeps_bengali_but_loses_inner_dots_and_bad_characters(): void
    {
        $this->assertSame('shell_php.png', UploadName::filename($this->realPng('shell.php.png'), UploadName::IMAGES));
        $this->assertSame('shell.png', UploadName::filename($this->realPng('shell.php56'), UploadName::IMAGES));
        $this->assertSame('পৌরসভা নোটিশ 09_48.png', UploadName::filename($this->realPng('পৌরসভা নোটিশ 09.48.png'), UploadName::IMAGES));
        $this->assertSame('passwd.png', UploadName::filename($this->realPng('../../etc/passwd.png'), UploadName::IMAGES));
        $this->assertSame('file.png', UploadName::filename($this->realPng('....png'), UploadName::IMAGES));
    }

    public function test_a_site_logo_named_php56_is_stored_as_png(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $before = glob(public_path('images/site-settings/*')) ?: [];

        $this->actingAs($admin)
            ->post(route('setting-update'), ['site_name' => 'Test', 'site_logo' => $this->realPng('site_logo.php56')])
            ->assertSessionHasNoErrors();

        $added = array_values(array_diff(glob(public_path('images/site-settings/*')) ?: [], $before));
        try {
            $this->assertCount(1, $added);
            $this->assertStringEndsWith('.png', $added[0]);
        } finally {
            foreach ($added as $file) {
                File::delete($file);
            }
        }
    }
}
