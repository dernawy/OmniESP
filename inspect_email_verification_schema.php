<?php


declare(strict_types=1);

/**
 * Temporary diagnostic script for investigating the
 * email_verification_tokens Doctrine schema comparison.
 *
 * Displays:
 * - Indexes declared in the Doctrine entity metadata.
 * - Indexes actually reported by the database schema manager.
 *
 * This script performs read-only inspection.
 */

require_once __DIR__ . '/vendor/autoload.php';

use App\Kernel;
use App\Modules\User\Domain\Entity\EmailVerificationToken;

$kernel = new Kernel('dev', true);
$kernel->boot();

try {
    $entityManager = $kernel->getContainer()
        ->get('doctrine')
        ->getManager();

    $connection = $entityManager->getConnection();

    $metadata = $entityManager->getClassMetadata(
        EmailVerificationToken::class
    );

    echo "\n========== DOCTRINE ENTITY INDEXES ==========\n";

    print_r($metadata->table['indexes'] ?? []);

    echo "\n========== DATABASE INDEXES ==========\n";

    $schemaManager = $connection->createSchemaManager();

    $indexes = $schemaManager->listTableIndexes(
        'email_verification_tokens'
    );

    foreach ($indexes as $index) {
        echo "\nIndex: " . $index->getName() . "\n";
        echo "Columns: " . implode(', ', $index->getColumns()) . "\n";
        echo "Unique: " . ($index->isUnique() ? 'Yes' : 'No') . "\n";
        echo "Primary: " . ($index->isPrimary() ? 'Yes' : 'No') . "\n";

        echo "Flags: ";
        print_r($index->getFlags());

        echo "Options: ";
        print_r($index->getOptions());
    }
} finally {
    $kernel->shutdown();
}
