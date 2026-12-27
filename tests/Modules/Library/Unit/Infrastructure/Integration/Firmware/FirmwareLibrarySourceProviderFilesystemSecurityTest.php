<?php

declare(strict_types=1);

namespace App\Tests\Modules\Library\Unit\Infrastructure\Integration\Firmware;

use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Library\Infrastructure\Integration\Firmware\FirmwareLibrarySourceProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

final class FirmwareLibrarySourceProviderFilesystemSecurityTest extends TestCase
{
    private string $storageRoot;

    protected function setUp(): void
    {
        $this->storageRoot = sys_get_temp_dir()
            . DIRECTORY_SEPARATOR
            . 'omni-library-security-'
            . bin2hex(random_bytes(8));

        self::assertTrue(mkdir($this->storageRoot, 0770, true));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->storageRoot);
    }

    public function testItRejectsASymlinkedLibraryDirectory(): void
    {
        if (!function_exists('symlink')) {
            self::markTestSkipped('Symlinks are unavailable.');
        }

        $libraryId = Uuid::v4()->toRfc4122();
        $versionId = Uuid::v4()->toRfc4122();

        $outside = $this->storageRoot . '-outside';

        self::assertTrue(mkdir($outside, 0770, true));

        try {
            $link = $this->storageRoot
                . DIRECTORY_SEPARATOR
                . $libraryId;

            if (!@symlink($outside, $link)) {
                self::markTestSkipped(
                    'The current operating system does not permit creating symlinks.',
                );
            }

            $snapshot = new FirmwareGenerationSnapshot([
                'libraries' => [[
                    'library_id' => $libraryId,
                    'version_id' => $versionId,
                    'archive_storage_key' => $libraryId
                        . '/'
                        . $versionId
                        . '/archive.zip',
                    'archive_sha256' => str_repeat('a', 64),
                    'files' => [],
                ]],
            ]);

            $provider = new FirmwareLibrarySourceProvider(
                $this->storageRoot,
            );

            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage(
                'A selected library directory is missing or unsafe.',
            );

            iterator_to_array($provider->provide($snapshot));
        } finally {
            $this->removeDirectory($outside);
        }
    }

    private function removeDirectory(string $directory): void
    {
        if (is_link($directory)) {
            unlink($directory);

            return;
        }

        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(
                $directory,
                \FilesystemIterator::SKIP_DOTS,
            ),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );

        foreach ($iterator as $item) {
            if ($item->isDir() && !$item->isLink()) {
                rmdir($item->getPathname());
            } else {
                unlink($item->getPathname());
            }
        }

        rmdir($directory);
    }
}
