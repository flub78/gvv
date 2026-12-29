<?php

/**
 * @feature Listes de diffusion
 */

use PHPUnit\Framework\TestCase;

/**
 * Test class for email helper functions
 *
 * Tests validation, normalization, deduplication, chunking,
 * export generation, and mailto URL generation.
 *
 * @package tests
 * @see application/helpers/email_helper.php
 */
class EmailHelperTest extends TestCase
{
    // ========================================================================
    // Email Validation Tests
    // ========================================================================

    /**
     * Scénario: Les adresses email correctes sont acceptées
     *   Étant donné des adresses correctes, avec des points, des chiffres ou un sous-domaine
     *   Quand on les contrôle
     *   Alors elles sont toutes acceptées
     */
    public function testValidateEmail_ValidEmails_ReturnsTrue()
    {
        $this->assertTrue(validate_email('test@example.com'));
        $this->assertTrue(validate_email('user.name@domain.co.uk'));
        $this->assertTrue(validate_email('firstname.lastname@example.com'));
        $this->assertTrue(validate_email('email@subdomain.example.com'));
        $this->assertTrue(validate_email('1234567890@example.com'));
    }

    /**
     * Scénario: Les adresses email mal formées sont refusées
     *   Étant donné des adresses incomplètes ou avec un caractère en trop
     *   Quand on les contrôle
     *   Alors elles sont toutes refusées
     */
    public function testValidateEmail_InvalidEmails_ReturnsFalse()
    {
        $this->assertFalse(validate_email('plainaddress'));
        $this->assertFalse(validate_email('@missinglocal.com'));
        $this->assertFalse(validate_email('missing@domain'));
        $this->assertFalse(validate_email('missing.domain@.com'));
        $this->assertFalse(validate_email('two@@example.com'));
    }

    /**
     * Scénario: Une adresse email absente est refusée
     *   Étant donné une saisie vide
     *   Quand on contrôle l'adresse
     *   Alors elle est refusée
     */
    public function testValidateEmail_EmptyString_ReturnsFalse()
    {
        $this->assertFalse(validate_email(''));
        $this->assertFalse(validate_email(NULL));
    }

    // ========================================================================
    // Email Normalization Tests
    // ========================================================================

    /**
     * Scénario: Les adresses sont uniformisées
     *   Étant donné une même adresse écrite avec des majuscules ou des espaces autour
     *   Quand elle est mise en forme
     *   Alors elle est toujours écrite en minuscules et sans espace
     */
    public function testNormalizeEmail_LowercasesAndTrims()
    {
        $this->assertEquals('test@example.com', normalize_email('TEST@EXAMPLE.COM'));
        $this->assertEquals('test@example.com', normalize_email('Test@Example.Com'));
        $this->assertEquals('test@example.com', normalize_email('  test@example.com  '));
        $this->assertEquals('test@example.com', normalize_email('  TEST@EXAMPLE.COM  '));
    }

    /**
     * Scénario: Uniformiser une adresse absente ne donne rien
     *   Étant donné une saisie vide
     *   Quand elle est mise en forme
     *   Alors le résultat est vide
     */
    public function testNormalizeEmail_EmptyString_ReturnsEmpty()
    {
        $this->assertEquals('', normalize_email(''));
        $this->assertEquals('', normalize_email(NULL));
    }

    // ========================================================================
    // Email Deduplication Tests
    // ========================================================================

    /**
     * Scénario: Un destinataire présent deux fois n'est gardé qu'une fois
     *   Étant donné une liste où la même adresse figure en minuscules et en majuscules
     *   Quand on retire les doublons
     *   Alors chaque adresse ne figure plus qu'une fois
     */
    public function testDeduplicateEmails_CaseInsensitive()
    {
        $emails = array(
            array('email' => 'test@example.com'),
            array('email' => 'TEST@EXAMPLE.COM'),
            array('email' => 'other@example.com')
        );

        $result = deduplicate_emails($emails);

        $this->assertCount(2, $result);
        $this->assertEquals('test@example.com', $result[0]['email']);
        $this->assertEquals('other@example.com', $result[1]['email']);
    }

    /**
     * Scénario: Les doublons sont retirés d'une simple liste d'adresses
     *   Étant donné une simple liste d'adresses où la même figure en minuscules et en majuscules
     *   Quand on retire les doublons
     *   Alors chaque adresse ne figure plus qu'une fois
     */
    public function testDeduplicateEmails_StringArray()
    {
        $emails = array(
            'test@example.com',
            'TEST@EXAMPLE.COM',
            'other@example.com'
        );

        $result = deduplicate_emails($emails);

        $this->assertCount(2, $result);
        $this->assertEquals('test@example.com', $result[0]);
        $this->assertEquals('other@example.com', $result[1]);
    }

    /**
     * Scénario: Retirer les doublons d'une liste vide ne donne rien
     *   Étant donné une liste d'adresses vide
     *   Quand on retire les doublons
     *   Alors la liste reste vide
     */
    public function testDeduplicateEmails_EmptyArray_ReturnsEmpty()
    {
        $this->assertCount(0, deduplicate_emails(array()));
    }

    /**
     * Scénario: Les destinataires sans adresse sont écartés
     *   Étant donné une liste de destinataires dont l'un n'a pas d'adresse
     *   Quand on retire les doublons
     *   Alors il ne reste que les destinataires qui ont une adresse
     */
    public function testDeduplicateEmails_SkipsEmptyEntries()
    {
        $emails = array(
            array('email' => 'test@example.com'),
            array('email' => ''),
            array('email' => 'other@example.com')
        );

        $result = deduplicate_emails($emails);

        $this->assertCount(2, $result);
    }

    // ========================================================================
    // Email Chunking Tests
    // ========================================================================

    /**
     * Scénario: Une longue liste est partagée en groupes de vingt destinataires
     *   Étant donné une liste de 87 destinataires
     *   Quand on la partage en groupes de vingt
     *   Alors quatre groupes de vingt sont formés
     *   Et un dernier groupe contient les sept restants
     */
    public function testChunkEmails_Standard20PerChunk()
    {
        $emails = range(1, 87);
        $chunks = chunk_emails($emails, 20);

        $this->assertCount(5, $chunks);
        $this->assertCount(20, $chunks[0]);
        $this->assertCount(20, $chunks[1]);
        $this->assertCount(20, $chunks[2]);
        $this->assertCount(20, $chunks[3]);
        $this->assertCount(7, $chunks[4]);
    }

    /**
     * Scénario: La taille des groupes de destinataires peut être choisie
     *   Étant donné une liste de cent destinataires
     *   Quand on la partage en groupes de trente
     *   Alors trois groupes complets et un groupe de dix sont formés
     */
    public function testChunkEmails_CustomSize()
    {
        $emails = range(1, 100);
        $chunks = chunk_emails($emails, 30);

        $this->assertCount(4, $chunks);
        $this->assertCount(30, $chunks[0]);
        $this->assertCount(10, $chunks[3]);
    }

    /**
     * Scénario: Partager une liste vide ne forme aucun groupe
     *   Étant donné une liste de destinataires vide
     *   Quand on la partage en groupes
     *   Alors aucun groupe n'est formé
     */
    public function testChunkEmails_EmptyArray_ReturnsEmpty()
    {
        $this->assertCount(0, chunk_emails(array(), 20));
    }

    /**
     * Scénario: Une taille de groupe impossible ne forme aucun groupe
     *   Étant donné une liste de destinataires
     *   Quand on la partage en groupes d'une taille nulle ou négative
     *   Alors aucun groupe n'est formé
     */
    public function testChunkEmails_InvalidSize_ReturnsEmpty()
    {
        $emails = range(1, 50);
        $this->assertCount(0, chunk_emails($emails, 0));
        $this->assertCount(0, chunk_emails($emails, -1));
    }

    // ========================================================================
    // TXT Export Generation Tests
    // ========================================================================

    /**
     * Scénario: Exporter les adresses séparées par des virgules
     *   Étant donné une liste de trois destinataires
     *   Quand on exporte les adresses en choisissant la virgule
     *   Alors les trois adresses sont séparées par des virgules
     */
    public function testGenerateTxtExport_CommaSeparated()
    {
        $emails = array(
            array('email' => 'test1@example.com'),
            array('email' => 'test2@example.com'),
            array('email' => 'test3@example.com')
        );

        $result = generate_txt_export($emails, ',');

        $this->assertEquals('test1@example.com, test2@example.com, test3@example.com', $result);
    }

    /**
     * Scénario: Exporter les adresses séparées par des points-virgules
     *   Étant donné une liste de deux destinataires
     *   Quand on exporte les adresses en choisissant le point-virgule
     *   Alors les deux adresses sont séparées par un point-virgule
     */
    public function testGenerateTxtExport_SemicolonSeparated()
    {
        $emails = array(
            array('email' => 'test1@example.com'),
            array('email' => 'test2@example.com')
        );

        $result = generate_txt_export($emails, ';');

        $this->assertEquals('test1@example.com; test2@example.com', $result);
    }

    /**
     * Scénario: Exporter une simple liste d'adresses
     *   Étant donné une simple liste d'adresses sans autre information
     *   Quand on exporte les adresses
     *   Alors elles figurent toutes dans l'export
     */
    public function testGenerateTxtExport_StringArray()
    {
        $emails = array('test1@example.com', 'test2@example.com');

        $result = generate_txt_export($emails, ',');

        $this->assertEquals('test1@example.com, test2@example.com', $result);
    }

    /**
     * Scénario: Exporter une liste vide ne donne rien
     *   Étant donné une liste de destinataires vide
     *   Quand on exporte les adresses
     *   Alors l'export est vide
     */
    public function testGenerateTxtExport_EmptyArray_ReturnsEmpty()
    {
        $this->assertEquals('', generate_txt_export(array(), ','));
    }

    // ========================================================================
    // Mailto URL Generation Tests
    // ========================================================================

    /**
     * Scénario: Écrire à plusieurs destinataires depuis sa messagerie
     *   Étant donné une liste de deux destinataires
     *   Quand on prépare un message qui leur est adressé
     *   Alors les deux adresses figurent parmi les destinataires
     */
    public function testGenerateMailto_ToField()
    {
        $emails = array('test1@example.com', 'test2@example.com');
        $params = array('field' => 'to');

        $result = generate_mailto($emails, $params);

        $this->assertEquals('mailto:test1@example.com, test2@example.com', $result);
    }

    /**
     * Scénario: Mettre les destinataires en copie
     *   Étant donné une liste d'un destinataire
     *   Quand on prépare un message où la liste est en copie
     *   Alors l'adresse figure en copie et non parmi les destinataires
     */
    public function testGenerateMailto_CcField()
    {
        $emails = array('test@example.com');
        $params = array('field' => 'cc');

        $result = generate_mailto($emails, $params);

        $this->assertEquals('mailto:?cc=test%40example.com', $result);
    }

    /**
     * Scénario: Mettre les destinataires en copie cachée
     *   Étant donné une liste d'un destinataire
     *   Quand on prépare un message où la liste est en copie cachée
     *   Alors l'adresse figure en copie cachée et non parmi les destinataires
     */
    public function testGenerateMailto_BccField()
    {
        $emails = array('test@example.com');
        $params = array('field' => 'bcc');

        $result = generate_mailto($emails, $params);

        $this->assertEquals('mailto:?bcc=test%40example.com', $result);
    }

    /**
     * Scénario: Préparer un message avec un objet
     *   Étant donné une liste d'un destinataire
     *   Quand on prépare un message avec un objet
     *   Alors l'objet est déjà rempli dans le message
     */
    public function testGenerateMailto_WithSubject()
    {
        $emails = array('test@example.com');
        $params = array(
            'field' => 'to',
            'subject' => 'Test Subject'
        );

        $result = generate_mailto($emails, $params);

        $this->assertStringContainsString('subject=Test+Subject', $result);
    }

    /**
     * Scénario: Préparer un message avec une adresse de réponse
     *   Étant donné une liste d'un destinataire
     *   Quand on prépare un message avec une adresse de réponse
     *   Alors l'adresse de réponse est déjà remplie dans le message
     */
    public function testGenerateMailto_WithReplyTo()
    {
        $emails = array('test@example.com');
        $params = array(
            'field' => 'to',
            'reply_to' => 'reply@example.com'
        );

        $result = generate_mailto($emails, $params);

        $this->assertStringContainsString('reply-to=reply%40example.com', $result);
    }

    /**
     * Scénario: Préparer un message sans destinataire
     *   Étant donné une liste de destinataires vide
     *   Quand on prépare un message
     *   Alors le message s'ouvre sans destinataire
     */
    public function testGenerateMailto_EmptyEmails_ReturnsBasicMailto()
    {
        $result = generate_mailto(array(), array());
        $this->assertEquals('mailto:', $result);
    }

    /**
     * Scénario: Une liste trop longue ne peut pas être transmise à la messagerie
     *   Étant donné une liste de cent destinataires
     *   Quand on prépare un message qui leur est adressé
     *   Alors la préparation est refusée car la liste est trop longue
     */
    public function testGenerateMailto_TooLong_ReturnsFalse()
    {
        // Create a very long email list that exceeds 2000 characters
        $emails = array();
        for ($i = 0; $i < 100; $i++) {
            $emails[] = 'very.long.email.address.number.' . $i . '@example.com';
        }

        $result = generate_mailto($emails, array('field' => 'to'));

        $this->assertFalse($result);
    }

    // ========================================================================
    // Text Email Parsing Tests
    // ========================================================================

    /**
     * Scénario: Importer un texte contenant une adresse par ligne
     *   Étant donné un texte de trois lignes contenant chacune une adresse
     *   Quand on l'importe
     *   Alors les trois adresses sont reconnues avec leur numéro de ligne
     */
    public function testParseTextEmails_ValidEmails()
    {
        $content = "test1@example.com\ntest2@example.com\ntest3@example.com";

        $result = parse_text_emails($content);

        $this->assertCount(3, $result);
        $this->assertEquals('test1@example.com', $result[0]['email']);
        $this->assertTrue($result[0]['valid']);
        $this->assertEquals(1, $result[0]['line']);
    }

    /**
     * Scénario: Les lignes incorrectes d'un import sont signalées
     *   Étant donné un texte dont une ligne sur trois ne contient pas d'adresse correcte
     *   Quand on l'importe
     *   Alors les deux adresses correctes sont reconnues
     *   Et la ligne incorrecte est signalée avec une explication
     */
    public function testParseTextEmails_MixedValidAndInvalid()
    {
        $content = "test1@example.com\ninvalid-email\ntest2@example.com";

        $result = parse_text_emails($content);

        $this->assertCount(3, $result);
        $this->assertTrue($result[0]['valid']);
        $this->assertFalse($result[1]['valid']);
        $this->assertStringContainsString('Invalid email format', $result[1]['error']);
        $this->assertTrue($result[2]['valid']);
    }

    /**
     * Scénario: Les lignes vides d'un import sont ignorées
     *   Étant donné un texte contenant deux adresses et des lignes vides
     *   Quand on l'importe
     *   Alors seules les deux adresses sont retenues
     */
    public function testParseTextEmails_SkipsEmptyLines()
    {
        $content = "test1@example.com\n\n\ntest2@example.com\n";

        $result = parse_text_emails($content);

        $this->assertCount(2, $result);
    }

    /**
     * Scénario: Importer un texte vide ne donne aucune adresse
     *   Étant donné un texte vide
     *   Quand on l'importe
     *   Alors aucune adresse n'est retenue
     */
    public function testParseTextEmails_EmptyContent_ReturnsEmpty()
    {
        $this->assertCount(0, parse_text_emails(''));
    }

    /**
     * Scénario: Le nom écrit avant l'adresse est conservé à l'import
     *   Étant donné une ligne contenant un prénom, un nom puis une adresse
     *   Quand on l'importe
     *   Alors l'adresse est retenue avec le nom de la personne
     */
    public function testParseTextEmails_KeepsNameAfterBareEmail()
    {
        $content = "Jean Dupont jean@example.com";

        $result = parse_text_emails($content);

        $this->assertCount(1, $result);
        $this->assertEquals('jean@example.com', $result[0]['email']);
        $this->assertEquals('Jean Dupont', $result[0]['name']);
        $this->assertTrue($result[0]['valid']);
    }

    /**
     * Scénario: Le numéro de téléphone écrit après l'adresse est conservé à l'import
     *   Étant donné une ligne contenant une adresse puis un numéro de téléphone
     *   Quand on l'importe
     *   Alors l'adresse est retenue avec le numéro de téléphone
     */
    public function testParseTextEmails_KeepsPhoneNumberAfterEmail()
    {
        $content = "jean@example.com 06 12 34 56 78";

        $result = parse_text_emails($content);

        $this->assertCount(1, $result);
        $this->assertEquals('jean@example.com', $result[0]['email']);
        $this->assertEquals('06 12 34 56 78', $result[0]['name']);
    }

    /**
     * Scénario: Un nom commun à plusieurs adresses est associé à chacune
     *   Étant donné une ligne contenant deux adresses puis le nom du couple
     *   Quand on l'importe
     *   Alors les deux adresses sont retenues avec ce nom
     */
    public function testParseTextEmails_SharesLeftoverNameAcrossMultipleEmails()
    {
        $content = "jean@exemple.fr, paul@exemple.fr Jean et Paul Dupont";

        $result = parse_text_emails($content);

        $this->assertCount(2, $result);
        $this->assertEquals('jean@exemple.fr', $result[0]['email']);
        $this->assertEquals('Jean et Paul Dupont', $result[0]['name']);
        $this->assertEquals('paul@exemple.fr', $result[1]['email']);
        $this->assertEquals('Jean et Paul Dupont', $result[1]['name']);
    }

    /**
     * Scénario: Des adresses sans autre texte n'ont pas de nom
     *   Étant donné une ligne contenant seulement deux adresses
     *   Quand on l'importe
     *   Alors les deux adresses sont retenues sans nom
     */
    public function testParseTextEmails_BareEmailWithoutExtraText_HasEmptyName()
    {
        $content = "test1@example.com, test2@example.com";

        $result = parse_text_emails($content);

        $this->assertCount(2, $result);
        $this->assertEquals('', $result[0]['name']);
        $this->assertEquals('', $result[1]['name']);
    }

    /**
     * Scénario: Le nom placé devant une adresse entre chevrons est conservé
     *   Étant donné une ligne contenant un nom puis une adresse entre chevrons
     *   Quand on l'importe
     *   Alors l'adresse est retenue avec ce nom
     */
    public function testParseTextEmails_BracketFormat_StillUsesNameBeforeBrackets()
    {
        $content = "Jean Dupont <jean@example.com>";

        $result = parse_text_emails($content);

        $this->assertCount(1, $result);
        $this->assertEquals('jean@example.com', $result[0]['email']);
        $this->assertEquals('Jean Dupont', $result[0]['name']);
    }

    // ========================================================================
    // CSV Email Parsing Tests
    // ========================================================================

    /**
     * Scénario: Importer un fichier de tableur contenant des noms et des adresses
     *   Étant donné un fichier avec une ligne de titres, une colonne de noms et une colonne d'adresses
     *   Quand on l'importe
     *   Alors les adresses sont retenues sans la ligne de titres
     */
    public function testParseCsvEmails_BasicParsing()
    {
        $content = "Name,Email\nJohn Doe,john@example.com\nJane Smith,jane@example.com";
        $config = array(
            'email_col' => 1,
            'has_header' => TRUE,
            'delimiter' => ','
        );

        $result = parse_csv_emails($content, $config);

        $this->assertCount(2, $result);
        $this->assertEquals('john@example.com', $result[0]['email']);
        $this->assertTrue($result[0]['valid']);
    }

    /**
     * Scénario: Le prénom et le nom d'un fichier de tableur sont réunis
     *   Étant donné un fichier avec des colonnes pour le prénom, le nom et l'adresse
     *   Quand on l'importe
     *   Alors l'adresse est retenue avec le prénom suivi du nom
     */
    public function testParseCsvEmails_WithNameColumns()
    {
        $content = "Firstname,Lastname,Email\nJohn,Doe,john@example.com";
        $config = array(
            'email_col' => 2,
            'firstname_col' => 0,
            'name_col' => 1,
            'has_header' => TRUE,
            'delimiter' => ','
        );

        $result = parse_csv_emails($content, $config);

        $this->assertEquals('John', $result[0]['firstname']);
        $this->assertEquals('Doe', $result[0]['name']);
        $this->assertEquals('John Doe', $result[0]['display_name']);
    }

    /**
     * Scénario: Importer un fichier de tableur séparé par des points-virgules
     *   Étant donné un fichier dont les colonnes sont séparées par des points-virgules
     *   Quand on l'importe en indiquant ce séparateur
     *   Alors l'adresse est retenue
     */
    public function testParseCsvEmails_SemicolonDelimiter()
    {
        $content = "Name;Email\nJohn;john@example.com";
        $config = array(
            'email_col' => 1,
            'has_header' => TRUE,
            'delimiter' => ';'
        );

        $result = parse_csv_emails($content, $config);

        $this->assertCount(1, $result);
        $this->assertEquals('john@example.com', $result[0]['email']);
    }

    /**
     * Scénario: Importer un fichier de tableur sans ligne de titres
     *   Étant donné un fichier contenant seulement deux adresses
     *   Quand on l'importe en indiquant qu'il n'a pas de titres
     *   Alors les deux adresses sont retenues
     */
    public function testParseCsvEmails_NoHeader()
    {
        $content = "john@example.com\njane@example.com";
        $config = array(
            'email_col' => 0,
            'has_header' => FALSE,
            'delimiter' => ','
        );

        $result = parse_csv_emails($content, $config);

        $this->assertCount(2, $result);
    }

    /**
     * Scénario: Importer un fichier de tableur vide ne donne aucune adresse
     *   Étant donné un fichier vide
     *   Quand on l'importe
     *   Alors aucune adresse n'est retenue
     */
    public function testParseCsvEmails_EmptyContent_ReturnsEmpty()
    {
        $this->assertCount(0, parse_csv_emails('', array()));
    }

    /**
     * Scénario: Les colonnes supplémentaires d'un fichier de tableur sont conservées
     *   Étant donné un fichier avec le prénom, le nom, l'adresse et le téléphone
     *   Quand on l'importe sans préciser où se trouve l'adresse
     *   Alors l'adresse est trouvée
     *   Et le prénom, le nom et le téléphone lui sont associés
     */
    public function testParseCsvEmails_ScanAllColumns_KeepsExtraColumnsAsDisplayName()
    {
        // email_col = -1 (scan all columns), as used by parse_email_string()
        // for auto-detected imports. Extra columns (name, phone...) beyond
        // the traditional firstname/lastname pair must be preserved.
        $content = "John,Doe,john@example.com,0612345678";
        $config = array('email_col' => -1, 'has_header' => false, 'delimiter' => ',');

        $result = parse_csv_emails($content, $config);

        $this->assertCount(1, $result);
        $this->assertEquals('john@example.com', $result[0]['email']);
        $this->assertEquals('John Doe 0612345678', $result[0]['display_name']);
    }

    /**
     * Scénario: L'adresse peut occuper la première colonne du fichier
     *   Étant donné un fichier avec l'adresse, le nom complet puis le téléphone
     *   Quand on l'importe sans préciser où se trouve l'adresse
     *   Alors l'adresse est trouvée
     *   Et le nom et le téléphone lui sont associés
     */
    public function testParseCsvEmails_ScanAllColumns_EmailInFirstColumn_KeepsOtherColumns()
    {
        $content = "john@example.com,John Doe,0612345678";
        $config = array('email_col' => -1, 'has_header' => false, 'delimiter' => ',');

        $result = parse_csv_emails($content, $config);

        $this->assertCount(1, $result);
        $this->assertEquals('john@example.com', $result[0]['email']);
        $this->assertEquals('John Doe 0612345678', $result[0]['display_name']);
    }

    // ========================================================================
    // Duplicate Detection Tests
    // ========================================================================

    /**
     * Scénario: Les adresses déjà présentes dans une liste sont repérées
     *   Étant donné une liste existante et de nouvelles adresses dont deux y figurent déjà
     *   Quand on compare les deux
     *   Alors les deux adresses déjà présentes sont signalées
     */
    public function testDetectDuplicates_FindsDuplicates()
    {
        $new_emails = array(
            'test1@example.com',
            'TEST2@EXAMPLE.COM',
            'new@example.com'
        );

        $existing_emails = array(
            'test1@example.com',
            'test2@example.com',
            'old@example.com'
        );

        $result = detect_duplicates($new_emails, $existing_emails);

        $this->assertCount(2, $result);
        $this->assertEquals('test1@example.com', $result[0]['new_email']);
        $this->assertEquals('TEST2@EXAMPLE.COM', $result[1]['new_email']);
    }

    /**
     * Scénario: Des adresses toutes nouvelles ne sont pas signalées
     *   Étant donné une liste existante et des adresses qui n'y figurent pas
     *   Quand on compare les deux
     *   Alors aucune adresse n'est signalée
     */
    public function testDetectDuplicates_NoDuplicates_ReturnsEmpty()
    {
        $new_emails = array('new1@example.com', 'new2@example.com');
        $existing_emails = array('old1@example.com', 'old2@example.com');

        $result = detect_duplicates($new_emails, $existing_emails);

        $this->assertCount(0, $result);
    }

    /**
     * Scénario: Une adresse déjà présente est repérée malgré les majuscules
     *   Étant donné une liste qui contient une adresse en minuscules
     *   Quand on la compare à la même adresse en majuscules
     *   Alors l'adresse est signalée comme déjà présente
     */
    public function testDetectDuplicates_CaseInsensitive()
    {
        $new_emails = array('TEST@EXAMPLE.COM');
        $existing_emails = array('test@example.com');

        $result = detect_duplicates($new_emails, $existing_emails);

        $this->assertCount(1, $result);
        $this->assertEquals('test@example.com', $result[0]['normalized']);
    }

    /**
     * Scénario: Une adresse déjà présente est repérée parmi des destinataires détaillés
     *   Étant donné une liste de destinataires et un nouveau destinataire de même adresse
     *   Quand on compare les deux
     *   Alors l'adresse est signalée comme déjà présente
     */
    public function testDetectDuplicates_AssociativeArrays()
    {
        $new_emails = array(
            array('email' => 'test@example.com')
        );

        $existing_emails = array(
            array('email' => 'test@example.com')
        );

        $result = detect_duplicates($new_emails, $existing_emails);

        $this->assertCount(1, $result);
    }

    // ========================================================================
    // Markdown Export Tests
    // ========================================================================

    /**
     * Scénario: La fiche d'une liste de diffusion présente ses destinataires
     *   Étant donné une liste avec un nom, une description et trois destinataires
     *   Quand on exporte sa fiche
     *   Alors le nom et la description y figurent
     *   Et le nombre de destinataires et leurs adresses y figurent
     */
    public function testGenerateMarkdownExport_BasicContent()
    {
        $list_data = array(
            'name' => 'Test List',
            'description' => 'A test email list'
        );
        $emails = array('test1@example.com', 'test2@example.com', 'test3@example.com');

        $result = generate_markdown_export($list_data, $emails);

        $this->assertStringContainsString('# Test List', $result);
        $this->assertStringContainsString('A test email list', $result);
        $this->assertStringContainsString('**Total:** 3 destinataire(s)', $result);
        $this->assertStringContainsString('- test1@example.com', $result);
        $this->assertStringContainsString('- test2@example.com', $result);
        $this->assertStringContainsString('- test3@example.com', $result);
    }

    /**
     * Scénario: La fiche d'une liste de diffusion indique ses dates
     *   Étant donné une liste dont on connaît les dates de création et de mise à jour
     *   Quand on exporte sa fiche
     *   Alors les deux dates y figurent
     */
    public function testGenerateMarkdownExport_WithTimestamps()
    {
        $list_data = array(
            'name' => 'Test List',
            'created_at' => '2025-11-02 10:00:00',
            'updated_at' => '2025-11-02 12:00:00'
        );
        $emails = array('test@example.com');

        $result = generate_markdown_export($list_data, $emails);

        $this->assertStringContainsString('**Créé le:** 2025-11-02 10:00:00', $result);
        $this->assertStringContainsString('**Mis à jour le:** 2025-11-02 12:00:00', $result);
    }

    /**
     * Scénario: La fiche d'une liste vide indique qu'elle n'a aucun destinataire
     *   Étant donné une liste de diffusion sans destinataire
     *   Quand on exporte sa fiche
     *   Alors elle indique un total de zéro et l'absence de destinataire
     */
    public function testGenerateMarkdownExport_EmptyEmails()
    {
        $list_data = array('name' => 'Empty List');
        $emails = array();

        $result = generate_markdown_export($list_data, $emails);

        $this->assertStringContainsString('# Empty List', $result);
        $this->assertStringContainsString('**Total:** 0 destinataire(s)', $result);
        $this->assertStringContainsString('*Aucun destinataire*', $result);
    }

    /**
     * Scénario: La fiche d'une liste sans description n'en mentionne pas
     *   Étant donné une liste de diffusion sans description
     *   Quand on exporte sa fiche
     *   Alors le nom et le nombre de destinataires y figurent
     *   Et aucune description n'est mentionnée
     */
    public function testGenerateMarkdownExport_NoDescription()
    {
        $list_data = array('name' => 'Test List');
        $emails = array('test@example.com');

        $result = generate_markdown_export($list_data, $emails);

        $this->assertStringContainsString('# Test List', $result);
        $this->assertStringContainsString('**Total:** 1 destinataire(s)', $result);
        $this->assertStringNotContainsString('Description:', $result);
    }

    /**
     * Scénario: La fiche d'une liste sans nom reçoit un titre par défaut
     *   Étant donné une liste de diffusion sans nom
     *   Quand on exporte sa fiche
     *   Alors un titre par défaut est utilisé
     */
    public function testGenerateMarkdownExport_MissingName()
    {
        $list_data = array('description' => 'Test description');
        $emails = array('test@example.com');

        $result = generate_markdown_export($list_data, $emails);

        // Should use default name
        $this->assertStringContainsString('# Email List', $result);
        $this->assertStringContainsString('Test description', $result);
    }
}
