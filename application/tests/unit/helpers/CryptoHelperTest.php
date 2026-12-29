<?php

/**
 * @feature Socle technique
 */

use PHPUnit\Framework\TestCase;

/**
 * Test class for crypto helper functions
 *
 * This test validates cryptographic helper functions for integer transformation
 * and reversible obfuscation with PHPUnit 8.x using a minimal bootstrap approach.
 */
class CryptoHelperTest extends TestCase
{
    /**
     * Test transformInteger with default keys on various inputs
     *
     * Scénario: Deux numéros différents donnent deux codes différents
     *   Étant donné plusieurs numéros
     *   Quand on les transforme en codes
     *   Alors chaque numéro a un code différent
     */
    public function testTransformIntegerWithDefaultKeys()
    {
        // Test zero
        $transformed = transformInteger(0);
        $this->assertIsInt($transformed);
        $this->assertGreaterThanOrEqual(0, $transformed);

        // Test small positive integers
        $transformed1 = transformInteger(1);
        $transformed10 = transformInteger(10);
        $transformed100 = transformInteger(100);

        $this->assertIsInt($transformed1);
        $this->assertIsInt($transformed10);
        $this->assertIsInt($transformed100);

        // Verify different inputs produce different outputs
        $this->assertNotEquals($transformed1, $transformed10);
        $this->assertNotEquals($transformed10, $transformed100);

        // Test larger integers
        $transformed1000 = transformInteger(1000);
        $transformed10000 = transformInteger(10000);

        $this->assertIsInt($transformed1000);
        $this->assertIsInt($transformed10000);
        $this->assertNotEquals($transformed1000, $transformed10000);
    }

    /**
     * Test transformInteger with custom keys
     *
     * Scénario: Le code d'un numéro dépend de la clé utilisée
     *   Étant donné un numéro et deux clés différentes
     *   Quand on le transforme en code avec chacune
     *   Alors les codes sont différents
     *   Et la même clé redonne toujours le même code
     */
    public function testTransformIntegerWithCustomKeys()
    {
        // Test with different custom keys
        $input = 42;
        $result1 = transformInteger($input, 11111, 22222);
        $result2 = transformInteger($input, 33333, 44444);
        $result3 = transformInteger($input, 11111, 22222); // Same keys as result1

        // Same input with different keys should produce different outputs
        $this->assertNotEquals($result1, $result2);

        // Same input with same keys should produce same output (deterministic)
        $this->assertEquals($result1, $result3);
    }

    /**
     * Test transformInteger with string input (numeric strings)
     *
     * Scénario: Un numéro saisi comme du texte donne le même code
     *   Étant donné un même numéro écrit comme un nombre et comme un texte
     *   Quand on les transforme en codes
     *   Alors les codes sont identiques
     */
    public function testTransformIntegerWithStringInput()
    {
        // Test numeric string conversion
        $resultFromString = transformInteger("123");
        $resultFromInt = transformInteger(123);

        // Should produce same result whether input is string or int
        $this->assertEquals($resultFromInt, $resultFromString);

        // Test with larger numeric string
        $this->assertIsInt(transformInteger("9999"));
    }

    /**
     * Test transformInteger with invalid inputs (should throw exceptions)
     *
     * Scénario: Un numéro négatif ne peut pas être transformé en code
     *   Étant donné un numéro négatif
     *   Quand on le transforme en code
     *   Alors l'opération est refusée avec une explication
     */
    public function testTransformIntegerWithInvalidInputs()
    {
        // Test negative integer
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'entrée doit être un entier positif");
        transformInteger(-1);
    }

    /**
     * Test transformInteger with non-numeric string
     *
     * Scénario: Un texte ne peut pas être transformé en code
     *   Étant donné un texte qui n'est pas un numéro
     *   Quand on le transforme en code
     *   Alors l'opération est refusée avec une explication
     */
    public function testTransformIntegerWithNonNumericString()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'entrée doit être un entier positif");
        transformInteger("abc");
    }

    /**
     * Test transformInteger with float (should throw exception)
     *
     * Scénario: Un nombre à virgule ne peut pas être transformé en code
     *   Étant donné un nombre à virgule
     *   Quand on le transforme en code
     *   Alors l'opération est refusée avec une explication
     */
    public function testTransformIntegerWithFloat()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'entrée doit être un entier positif");
        transformInteger(3.14);
    }

    /**
     * Test reverseTransform can decode encoded values with default keys
     *
     * Scénario: Un code permet de retrouver le numéro d'origine
     *   Étant donné des numéros transformés en codes
     *   Quand on effectue l'opération inverse
     *   Alors chaque numéro d'origine est retrouvé
     */
    public function testReverseTransformWithDefaultKeys()
    {
        // Test reversibility with various inputs
        $testValues = [0, 1, 10, 42, 100, 999, 1234, 9999, 12345, 99999];

        foreach ($testValues as $original) {
            $encoded = transformInteger($original);
            $decoded = reverseTransform($encoded);

            $this->assertEquals($original, $decoded,
                "Failed to reverse transform for value: $original");
        }
    }

    /**
     * Test reverseTransform with custom keys
     *
     * Scénario: Un code créé avec une clé choisie se déchiffre avec la même clé
     *   Étant donné des numéros transformés en codes avec une clé choisie
     *   Quand on effectue l'opération inverse avec cette clé
     *   Alors chaque numéro d'origine est retrouvé
     */
    public function testReverseTransformWithCustomKeys()
    {
        // Test reversibility with custom keys
        $key1 = 54321;
        $key2 = 98765;
        $testValues = [0, 5, 50, 500, 5000, 50000];

        foreach ($testValues as $original) {
            $encoded = transformInteger($original, $key1, $key2);
            $decoded = reverseTransform($encoded, $key1, $key2);

            $this->assertEquals($original, $decoded,
                "Failed to reverse transform for value: $original with custom keys");
        }
    }

    /**
     * Test reverseTransform with wrong keys (should NOT recover original)
     *
     * Scénario: Un code ne se déchiffre pas avec une autre clé
     *   Étant donné un numéro transformé en code avec une clé
     *   Quand on effectue l'opération inverse avec une autre clé
     *   Alors le numéro d'origine n'est pas retrouvé
     */
    public function testReverseTransformWithWrongKeys()
    {
        $original = 123;
        $encoded = transformInteger($original, 11111, 22222);

        // Try to decode with different keys
        $wrongDecoded = reverseTransform($encoded, 33333, 44444);

        // Should not recover the original value
        $this->assertNotEquals($original, $wrongDecoded,
            "Should not decode correctly with wrong keys");
    }

    /**
     * Test modInverse function with valid inputs
     */
    public function testModInverseWithValidInputs()
    {
        // Test basic modular inverse
        // 3 * modInverse(3, 7) ≡ 1 (mod 7)
        $inv = modInverse(3, 7);
        $this->assertEquals(1, (3 * $inv) % 7);

        // Test another case: 5 * modInverse(5, 11) ≡ 1 (mod 11)
        $inv = modInverse(5, 11);
        $this->assertEquals(1, (5 * $inv) % 11);

        // Test with larger numbers
        $inv = modInverse(17, 43);
        $this->assertEquals(1, (17 * $inv) % 43);
    }

    /**
     * Test modInverse with zero (should throw exception)
     */
    public function testModInverseWithZero()
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'inverse modulaire de 0 n'existe pas");
        modInverse(0, 7);
    }

    /**
     * Test modInverse with non-coprime numbers (should throw exception)
     */
    public function testModInverseWithNonCoprimeNumbers()
    {
        // 6 and 9 are not coprime (GCD = 3), so inverse doesn't exist
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("L'inverse modulaire n'existe pas");
        modInverse(6, 9);
    }

    /**
     * Test modInverse with negative input
     */
    public function testModInverseWithNegativeInput()
    {
        // modInverse should handle negative inputs by normalizing them
        $inv = modInverse(-3, 7);
        // -3 mod 7 = 4, so this should be the same as modInverse(4, 7)
        $invPositive = modInverse(4, 7);
        $this->assertEquals($invPositive, $inv);
    }

    /**
     * Test complete encode-decode cycle with edge cases
     *
     * Scénario: Les petits et les grands numéros se retrouvent à partir de leur code
     *   Étant donné des numéros allant de zéro à cent mille
     *   Quand on les transforme en codes puis on effectue l'opération inverse
     *   Alors chaque numéro d'origine est retrouvé
     */
    public function testCompleteEncodeDeCodeCycle()
    {
        // Test boundary values
        $edgeCases = [
            0,      // Minimum value
            1,      // Smallest positive
            255,    // Byte boundary
            256,    // Above byte boundary
            1000,   // Thousand
            10000,  // Ten thousand
            65535,  // 16-bit max
            100000, // Large value
        ];

        foreach ($edgeCases as $value) {
            $encoded = transformInteger($value);
            $decoded = reverseTransform($encoded);

            $this->assertEquals($value, $decoded,
                "Encode-decode cycle failed for edge case: $value");
        }
    }

    /**
     * Test that same input always produces same output (determinism)
     *
     * Scénario: Un même numéro donne toujours le même code
     *   Étant donné un numéro et une clé
     *   Quand on le transforme en code plusieurs fois
     *   Alors le code est toujours le même
     */
    public function testDeterministicBehavior()
    {
        $input = 12345;
        $key1 = 11111;
        $key2 = 22222;

        // Multiple transformations with same parameters should yield same result
        $result1 = transformInteger($input, $key1, $key2);
        $result2 = transformInteger($input, $key1, $key2);
        $result3 = transformInteger($input, $key1, $key2);

        $this->assertEquals($result1, $result2);
        $this->assertEquals($result2, $result3);
    }

    /**
     * Test that output is within expected modulo range
     */
    public function testOutputWithinModuloRange()
    {
        $prime = 1000000007; // The prime used in the implementation
        $testValues = [0, 1, 100, 1000, 10000, 100000];

        foreach ($testValues as $value) {
            $transformed = transformInteger($value);

            $this->assertLessThan($prime, $transformed,
                "Transformed value should be less than prime modulo");
            $this->assertGreaterThanOrEqual(0, $transformed,
                "Transformed value should be non-negative");
        }
    }

    /**
     * Test is_encrypted_backup with encrypted filenames
     *
     * Scénario: Une sauvegarde chiffrée est reconnue à son nom
     *   Étant donné des sauvegardes dont le nom indique qu'elles sont chiffrées
     *   Quand on les examine
     *   Alors elles sont toutes reconnues comme chiffrées, quelles que soient les majuscules
     */
    public function testIsEncryptedBackupWithEncryptedFilenames()
    {
        // Test various encrypted backup extensions
        $this->assertTrue(is_encrypted_backup('backup.enc.zip'));
        $this->assertTrue(is_encrypted_backup('backup.enc.tar.gz'));
        $this->assertTrue(is_encrypted_backup('backup.enc.tgz'));
        $this->assertTrue(is_encrypted_backup('backup.enc.gz'));

        // Test case insensitivity
        $this->assertTrue(is_encrypted_backup('backup.ENC.ZIP'));
        $this->assertTrue(is_encrypted_backup('backup.Enc.Tar.Gz'));

        // Test with path
        $this->assertTrue(is_encrypted_backup('/path/to/backup.enc.zip'));
    }

    /**
     * Test is_encrypted_backup with non-encrypted filenames
     *
     * Scénario: Une sauvegarde ordinaire n'est pas prise pour une sauvegarde chiffrée
     *   Étant donné des sauvegardes ordinaires et d'autres sortes de fichiers
     *   Quand on les examine
     *   Alors aucun n'est reconnu comme une sauvegarde chiffrée
     */
    public function testIsEncryptedBackupWithNonEncryptedFilenames()
    {
        // Test regular archive files
        $this->assertFalse(is_encrypted_backup('backup.zip'));
        $this->assertFalse(is_encrypted_backup('backup.tar.gz'));
        $this->assertFalse(is_encrypted_backup('backup.tgz'));
        $this->assertFalse(is_encrypted_backup('backup.gz'));

        // Test files with .enc in the middle but wrong pattern
        $this->assertFalse(is_encrypted_backup('backup.enc.txt'));
        $this->assertFalse(is_encrypted_backup('backup.enc'));

        // Test regular files
        $this->assertFalse(is_encrypted_backup('file.txt'));
        $this->assertFalse(is_encrypted_backup('document.pdf'));
    }

    /**
     * Test get_decrypted_filename with various encrypted filenames
     *
     * Scénario: Une sauvegarde déchiffrée retrouve son nom d'origine
     *   Étant donné des sauvegardes chiffrées
     *   Quand on cherche leur nom une fois déchiffrées
     *   Alors la marque de chiffrement a disparu et le reste du nom est inchangé
     */
    public function testGetDecryptedFilename()
    {
        // Test basic cases
        $this->assertEquals('backup.zip', get_decrypted_filename('backup.enc.zip'));
        $this->assertEquals('backup.tar.gz', get_decrypted_filename('backup.enc.tar.gz'));
        $this->assertEquals('backup.tgz', get_decrypted_filename('backup.enc.tgz'));
        $this->assertEquals('backup.gz', get_decrypted_filename('backup.enc.gz'));

        // Test case insensitivity
        $this->assertEquals('backup.ZIP', get_decrypted_filename('backup.enc.ZIP'));
        $this->assertEquals('backup.Tar.Gz', get_decrypted_filename('backup.enc.Tar.Gz'));

        // Test with path
        $this->assertEquals('/path/to/backup.zip',
            get_decrypted_filename('/path/to/backup.enc.zip'));

        // Test with complex filenames
        $this->assertEquals('my-backup-2024-01-15.zip',
            get_decrypted_filename('my-backup-2024-01-15.enc.zip'));
    }

    /**
     * Test get_decrypted_filename with non-encrypted filenames (should not change)
     *
     * Scénario: Le nom d'un fichier non chiffré n'est pas modifié
     *   Étant donné des fichiers qui ne sont pas des sauvegardes chiffrées
     *   Quand on cherche leur nom une fois déchiffrés
     *   Alors leur nom est inchangé
     */
    public function testGetDecryptedFilenameWithNonEncryptedFiles()
    {
        // Files that don't match the pattern should remain unchanged
        $this->assertEquals('backup.zip', get_decrypted_filename('backup.zip'));
        $this->assertEquals('file.txt', get_decrypted_filename('file.txt'));
        $this->assertEquals('backup.enc.txt', get_decrypted_filename('backup.enc.txt'));
    }

    /**
     * Test get_encrypted_filename with various filenames
     *
     * Scénario: Le nom d'une sauvegarde chiffrée indique qu'elle l'est
     *   Étant donné des sauvegardes ordinaires
     *   Quand on cherche leur nom une fois chiffrées
     *   Alors une marque de chiffrement est ajoutée au nom
     */
    public function testGetEncryptedFilename()
    {
        // Test basic cases
        $this->assertEquals('backup.enc.zip', get_encrypted_filename('backup.zip'));
        $this->assertEquals('backup.enc.tar.gz', get_encrypted_filename('backup.tar.gz'));
        $this->assertEquals('backup.enc.tgz', get_encrypted_filename('backup.tgz'));
        $this->assertEquals('backup.enc.gz', get_encrypted_filename('backup.gz'));

        // Test case insensitivity
        $this->assertEquals('backup.enc.ZIP', get_encrypted_filename('backup.ZIP'));
        $this->assertEquals('backup.enc.Tar.Gz', get_encrypted_filename('backup.Tar.Gz'));

        // Test with path
        $this->assertEquals('/path/to/backup.enc.zip',
            get_encrypted_filename('/path/to/backup.zip'));

        // Test with complex filenames
        $this->assertEquals('my-backup-2024-01-15.enc.zip',
            get_encrypted_filename('my-backup-2024-01-15.zip'));
    }

    /**
     * Test get_encrypted_filename with non-archive files (should not change)
     *
     * Scénario: Seul le nom des sauvegardes reçoit la marque de chiffrement
     *   Étant donné des fichiers qui ne sont pas des sauvegardes
     *   Quand on cherche leur nom une fois chiffrés
     *   Alors leur nom est inchangé
     */
    public function testGetEncryptedFilenameWithNonArchiveFiles()
    {
        // Files that don't match archive patterns should remain unchanged
        $this->assertEquals('file.txt', get_encrypted_filename('file.txt'));
        $this->assertEquals('document.pdf', get_encrypted_filename('document.pdf'));
    }

    /**
     * Test encrypt_file with valid input
     *
     * Scénario: Un fichier chiffré n'est plus lisible
     *   Étant donné un fichier de texte et un mot de passe
     *   Quand on le chiffre
     *   Alors un nouveau fichier est obtenu
     *   Et son contenu ne laisse pas voir le texte d'origine
     */
    public function testEncryptFileWithValidInput()
    {
        // Create a temporary file to encrypt
        $tempFile = tempnam(sys_get_temp_dir(), 'test_encrypt_');
        $testContent = 'This is a test file for encryption';
        file_put_contents($tempFile, $testContent);

        $encryptedFile = $tempFile . '.enc';
        $passphrase = 'test_passphrase_123';

        try {
            // Test encryption
            $result = encrypt_file($tempFile, $encryptedFile, $passphrase);

            $this->assertTrue($result, 'Encryption should succeed');
            $this->assertFileExists($encryptedFile, 'Encrypted file should exist');

            // Verify the encrypted content is different from original
            $encryptedContent = file_get_contents($encryptedFile);
            $this->assertNotEquals($testContent, $encryptedContent,
                'Encrypted content should be different from original');

        } finally {
            // Cleanup
            if (file_exists($tempFile)) unlink($tempFile);
            if (file_exists($encryptedFile)) unlink($encryptedFile);
        }
    }

    /**
     * Test encrypt_file with default output filename
     *
     * Scénario: Un fichier chiffré est rangé à côté de l'original par défaut
     *   Étant donné un fichier de texte et un mot de passe
     *   Quand on le chiffre sans préciser où ranger le résultat
     *   Alors le fichier chiffré est placé à côté de l'original
     */
    public function testEncryptFileWithDefaultOutputFilename()
    {
        // Create a temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'test_default_');
        file_put_contents($tempFile, 'Test content');

        $expectedEncryptedFile = $tempFile . '.enc';
        $passphrase = 'test_pass';

        try {
            // Test encryption with null output file (should default to input + .enc)
            $result = encrypt_file($tempFile, null, $passphrase);

            $this->assertTrue($result);
            $this->assertFileExists($expectedEncryptedFile);

        } finally {
            if (file_exists($tempFile)) unlink($tempFile);
            if (file_exists($expectedEncryptedFile)) unlink($expectedEncryptedFile);
        }
    }

    /**
     * Test encrypt_file with non-existent input file
     *
     * Scénario: Chiffrer un fichier absent échoue
     *   Étant donné un fichier qui n'existe pas
     *   Quand on demande son chiffrement
     *   Alors l'échec est signalé
     */
    public function testEncryptFileWithNonExistentFile()
    {
        $nonExistentFile = '/tmp/nonexistent_file_' . uniqid() . '.txt';
        $outputFile = '/tmp/output.enc';
        $passphrase = 'test_pass';

        $result = encrypt_file($nonExistentFile, $outputFile, $passphrase);

        $this->assertFalse($result, 'Should return false for non-existent input file');
    }

    /**
     * Test decrypt_file with valid encrypted file
     *
     * Scénario: Un fichier chiffré se déchiffre avec le bon mot de passe
     *   Étant donné un fichier chiffré avec un mot de passe
     *   Quand on le déchiffre avec ce mot de passe
     *   Alors le contenu d'origine est retrouvé
     */
    public function testDecryptFileWithValidInput()
    {
        // Create and encrypt a file first
        $originalFile = tempnam(sys_get_temp_dir(), 'test_original_');
        $testContent = 'Secret content to be encrypted and decrypted';
        file_put_contents($originalFile, $testContent);

        $encryptedFile = $originalFile . '.enc';
        $decryptedFile = $originalFile . '.dec';
        $passphrase = 'secure_passphrase_456';

        try {
            // First encrypt
            $encryptResult = encrypt_file($originalFile, $encryptedFile, $passphrase);
            $this->assertTrue($encryptResult, 'Encryption should succeed');

            // Then decrypt
            $decryptResult = decrypt_file($encryptedFile, $decryptedFile, $passphrase);
            $this->assertTrue($decryptResult, 'Decryption should succeed');

            // Verify decrypted content matches original
            $this->assertFileExists($decryptedFile);
            $decryptedContent = file_get_contents($decryptedFile);
            $this->assertEquals($testContent, $decryptedContent,
                'Decrypted content should match original');

        } finally {
            // Cleanup
            if (file_exists($originalFile)) unlink($originalFile);
            if (file_exists($encryptedFile)) unlink($encryptedFile);
            if (file_exists($decryptedFile)) unlink($decryptedFile);
        }
    }

    /**
     * Texte « Content » chiffré avec « bonne phrase ». Échantillon fixe : avec
     * un sel tiré au hasard, une mauvaise phrase produit environ une fois sur
     * 256 une fin de fichier plausible, et openssl ne signale alors rien.
     */
    const SAUVEGARDE_CHIFFREE = 'U2FsdGVkX193t8jCKWZOfaT2N13ndmDAtlbzgQBKvHs=';

    /** Écrit l'échantillon, vérifie qu'il est lisible avec sa phrase. */
    private function ecrire_sauvegarde_chiffree($chiffre, $dechiffre)
    {
        file_put_contents($chiffre, base64_decode(self::SAUVEGARDE_CHIFFREE));
        $this->assertTrue(decrypt_file($chiffre, $dechiffre, 'bonne phrase'));
        $this->assertSame('Content', file_get_contents($dechiffre));
        unlink($dechiffre);
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: Une sauvegarde n'est pas déchiffrée avec une mauvaise phrase secrète
     *   Étant donné une sauvegarde chiffrée, lisible avec sa phrase secrète
     *   Quand on tente de la déchiffrer avec une autre phrase secrète
     *   Alors le déchiffrement échoue
     */
    public function testDecryptFileWithWrongPassphrase()
    {
        $base = tempnam(sys_get_temp_dir(), 'test_wrong_pass_');
        $chiffre = $base . '.enc';
        $dechiffre = $base . '.dec';
        try {
            $this->ecrire_sauvegarde_chiffree($chiffre, $dechiffre);
            $this->assertFalse(
                decrypt_file($chiffre, $dechiffre, 'mauvaise phrase'));
        } finally {
            foreach (array($base, $chiffre, $dechiffre) as $f) {
                if (file_exists($f)) unlink($f);
            }
        }
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: Une sauvegarde déchiffrée avec une mauvaise phrase secrète donne la raison de l'échec
     *   Étant donné une sauvegarde chiffrée, lisible avec sa phrase secrète
     *   Quand on tente de la déchiffrer avec une autre phrase secrète
     *   Alors le déchiffrement échoue
     *   Et le message d'erreur de l'outil de chiffrement est rapporté
     */
    public function testOpensslEncRun_WrongPassphraseReportsError()
    {
        $base = tempnam(sys_get_temp_dir(), 'test_enc_run_');
        $chiffre = $base . '.enc';
        $dechiffre = $base . '.dec';
        try {
            $this->ecrire_sauvegarde_chiffree($chiffre, $dechiffre);
            $erreur = '';
            $code = openssl_enc_run(true, $chiffre, $dechiffre,
                'mauvaise phrase', $erreur);
            $this->assertNotSame(0, $code);
            $this->assertStringContainsString('bad decrypt', $erreur);
        } finally {
            foreach (array($base, $chiffre, $dechiffre) as $f) {
                if (file_exists($f)) unlink($f);
            }
        }
    }

    /**
     * Test decrypt_file with non-existent input file
     *
     * Scénario: Déchiffrer un fichier absent échoue
     *   Étant donné un fichier chiffré qui n'existe pas
     *   Quand on demande son déchiffrement
     *   Alors l'échec est signalé
     */
    public function testDecryptFileWithNonExistentFile()
    {
        $nonExistentFile = '/tmp/nonexistent_encrypted_' . uniqid() . '.enc';
        $outputFile = '/tmp/decrypted.txt';
        $passphrase = 'test_pass';

        $result = decrypt_file($nonExistentFile, $outputFile, $passphrase);

        $this->assertFalse($result, 'Should return false for non-existent input file');
    }

    /**
     * Test encrypt/decrypt round-trip with different file sizes
     *
     * Scénario: Le chiffrement fonctionne quelle que soit la taille du fichier
     *   Étant donné des fichiers petits, moyens et grands, de texte ou non
     *   Quand on les chiffre puis on les déchiffre
     *   Alors chaque contenu d'origine est retrouvé
     */
    public function testEncryptDecryptRoundTripWithDifferentSizes()
    {
        $passphrase = 'test_round_trip_pass';

        // Test with different content sizes
        $testCases = [
            'Small' => 'Small content',
            'Medium' => str_repeat('Medium size content. ', 100),
            'Large' => str_repeat('Large content block. ', 1000),
            'Binary' => random_bytes(1024), // Binary data
        ];

        foreach ($testCases as $label => $content) {
            $originalFile = tempnam(sys_get_temp_dir(), "test_${label}_");
            $encryptedFile = $originalFile . '.enc';
            $decryptedFile = $originalFile . '.dec';

            try {
                file_put_contents($originalFile, $content);

                // Encrypt and decrypt
                $this->assertTrue(encrypt_file($originalFile, $encryptedFile, $passphrase),
                    "Encryption should succeed for $label");
                $this->assertTrue(decrypt_file($encryptedFile, $decryptedFile, $passphrase),
                    "Decryption should succeed for $label");

                // Verify content
                $this->assertEquals($content, file_get_contents($decryptedFile),
                    "Content should match after round-trip for $label");

            } finally {
                if (file_exists($originalFile)) unlink($originalFile);
                if (file_exists($encryptedFile)) unlink($encryptedFile);
                if (file_exists($decryptedFile)) unlink($decryptedFile);
            }
        }
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: Une sauvegarde chiffrée avant le correctif reste déchiffrable
     *   Étant donné une sauvegarde chiffrée par l'ancienne version de GVV
     *   Et la phrase secrète qui a servi à la chiffrer
     *   Quand l'administrateur la restaure avec la version actuelle
     *   Alors le contenu d'origine est retrouvé à l'identique
     */
    public function testDecryptFile_ReadsArchiveEncryptedWithLegacyCommand()
    {
        $passphrase = "legacy pass 'with' \"quotes\" & spaces";
        $content = random_bytes(2048);
        $originalFile = tempnam(sys_get_temp_dir(), 'test_legacy_');
        $encryptedFile = $originalFile . '.enc';
        $decryptedFile = $originalFile . '.dec';

        try {
            file_put_contents($originalFile, $content);
            // Commande utilisée par les versions précédentes de GVV
            exec(sprintf(
                'openssl enc -aes-256-cbc -pbkdf2 -salt -in %s -out %s -pass pass:%s 2>&1',
                escapeshellarg($originalFile),
                escapeshellarg($encryptedFile),
                escapeshellarg($passphrase)
            ), $out, $code);
            $this->assertSame(0, $code, implode("\n", $out));

            $this->assertTrue(decrypt_file($encryptedFile, $decryptedFile, $passphrase));
            $this->assertSame($content, file_get_contents($decryptedFile));
        } finally {
            foreach (array($originalFile, $encryptedFile, $decryptedFile) as $f) {
                if (file_exists($f)) unlink($f);
            }
        }
    }

    /**
     * @feature Sauvegarde et migrations
     * Scénario: La phrase secrète des sauvegardes n'est pas visible des autres processus
     *   Étant donné une phrase secrète de sauvegarde configurée
     *   Quand une sauvegarde est chiffrée ou déchiffrée
     *   Alors la phrase secrète ne figure pas dans la ligne de commande lancée
     */
    public function testOpensslEncCommand_NeverContainsPassphrase()
    {
        foreach (array(false, true) as $decrypt) {
            $command = openssl_enc_command($decrypt, '/x/in', '/x/out');
            $joined = implode(' ', $command);
            $this->assertStringNotContainsString('pass:', $joined);
            $this->assertStringNotContainsString('env:', $joined);
            $this->assertContains('fd:3', $command);
        }
    }
}

?>
