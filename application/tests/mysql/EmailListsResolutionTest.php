<?php

/**
 * @feature Listes de diffusion
 */

use PHPUnit\Framework\TestCase;

/**
 * MySQL integration tests for email_lists_model address resolution with sublists
 *
 * Tests textual_list() and detailed_list() methods to ensure:
 * - Sublists are resolved correctly
 * - Deduplication works across all sources
 * - Metadata is properly assigned
 *
 * @package tests
 * @see application/models/email_lists_model.php
 */
class EmailListsResolutionTest extends TestCase
{
    protected $CI;
    protected $db;
    protected $model;
    protected $test_user_id;

    protected function setUp(): void
    {
        // Get CodeIgniter instance
        $this->CI =& get_instance();
        $this->db = $this->CI->db;

        // Load the email_lists_model
        $this->CI->load->model('email_lists_model');
        $this->model = $this->CI->email_lists_model;

        // Get a real user ID for testing
        $user_query = $this->db->query("SELECT id FROM users LIMIT 1");
        $user = $user_query->row_array();
        $this->test_user_id = $user ? $user['id'] : 1;

        // Cleanup any leftover test data
        $this->cleanupTestData();
    }

    protected function tearDown(): void
    {
        // Cleanup after each test
        $this->cleanupTestData();
    }

    /**
     * Helper method to clean up test data
     */
    protected function cleanupTestData()
    {
        // Delete sublists first (FK constraint)
        $this->db->query("DELETE FROM email_list_sublists WHERE parent_list_id IN (
            SELECT id FROM email_lists WHERE name LIKE 'TEST_RESOLUTION_%'
        )");

        // Delete external emails
        $this->db->query("DELETE FROM email_list_external WHERE email_list_id IN (
            SELECT id FROM email_lists WHERE name LIKE 'TEST_RESOLUTION_%'
        )");

        // Then delete lists
        $this->db->query("DELETE FROM email_lists WHERE name LIKE 'TEST_RESOLUTION_%'");
    }

    /**
     * Helper method to create a test list
     */
    protected function createTestList($name, $visible = 1)
    {
        return $this->model->create_list([
            'name' => $name,
            'created_by' => $this->test_user_id,
            'visible' => $visible
        ]);
    }

    /**
     * Helper method to add external emails to a list
     */
    protected function addExternalEmails($list_id, $emails)
    {
        foreach ($emails as $email) {
            $this->db->insert('email_list_external', [
                'email_list_id' => $list_id,
                'external_email' => $email,
                'external_name' => ''
            ]);
        }
    }

    /**
     * Helper method to add external emails with names to a list
     * $entries is an array of ['email' => ..., 'name' => ...]
     */
    protected function addExternalEmailsWithNames($list_id, $entries)
    {
        foreach ($entries as $entry) {
            $this->db->insert('email_list_external', [
                'email_list_id' => $list_id,
                'external_email' => $entry['email'],
                'external_name' => $entry['name']
            ]);
        }
    }

    /**
     * Test textual_list() with 1 sublist
     *
     * Scénario: Une liste comprend les destinataires de sa sous-liste
     *   Étant donné une liste vide qui contient une sous-liste de deux adresses
     *   Quand on établit la liste des adresses
     *   Alors les deux adresses de la sous-liste y figurent
     */
    public function testTextualList_WithOneSublist_ReturnsAllEmails()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_1');

        // Create child list with emails
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_1');
        $this->addExternalEmails($child_id, ['child1@example.com', 'child2@example.com']);

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // Resolve emails
        $emails = $this->model->textual_list($parent_id);

        // Should contain emails from child list
        $this->assertContains('child1@example.com', $emails, 'Should contain child1@example.com');
        $this->assertContains('child2@example.com', $emails, 'Should contain child2@example.com');
        $this->assertCount(2, $emails, 'Should have 2 emails total');
    }

    /**
     * Test textual_list() with 3 sublists
     *
     * Scénario: Une liste réunit les destinataires de toutes ses sous-listes
     *   Étant donné une liste qui contient trois sous-listes d'une adresse chacune
     *   Quand on établit la liste des adresses
     *   Alors les trois adresses y figurent
     */
    public function testTextualList_WithThreeSublists_ReturnsAllEmails()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_3');

        // Create 3 child lists with different emails
        $child1_id = $this->createTestList('TEST_RESOLUTION_CHILD_3A');
        $this->addExternalEmails($child1_id, ['child1@example.com']);

        $child2_id = $this->createTestList('TEST_RESOLUTION_CHILD_3B');
        $this->addExternalEmails($child2_id, ['child2@example.com']);

        $child3_id = $this->createTestList('TEST_RESOLUTION_CHILD_3C');
        $this->addExternalEmails($child3_id, ['child3@example.com']);

        // Add sublist relationships
        $this->model->add_sublist($parent_id, $child1_id);
        $this->model->add_sublist($parent_id, $child2_id);
        $this->model->add_sublist($parent_id, $child3_id);

        // Resolve emails
        $emails = $this->model->textual_list($parent_id);

        // Should contain emails from all child lists
        $this->assertContains('child1@example.com', $emails);
        $this->assertContains('child2@example.com', $emails);
        $this->assertContains('child3@example.com', $emails);
        $this->assertCount(3, $emails, 'Should have 3 emails total');
    }

    /**
     * Test textual_list() with sublists + external emails
     *
     * Scénario: Une liste réunit ses propres destinataires et ceux de sa sous-liste
     *   Étant donné une liste qui a une adresse et une sous-liste qui en a une autre
     *   Quand on établit la liste des adresses
     *   Alors les deux adresses y figurent
     */
    public function testTextualList_WithSublistsAndExternal_MergesAllSources()
    {
        // Create parent list with external emails
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_MIX');
        $this->addExternalEmails($parent_id, ['parent@example.com']);

        // Create child list with emails
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_MIX');
        $this->addExternalEmails($child_id, ['child@example.com']);

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // Resolve emails
        $emails = $this->model->textual_list($parent_id);

        // Should contain emails from both sources
        $this->assertContains('parent@example.com', $emails, 'Should contain parent email');
        $this->assertContains('child@example.com', $emails, 'Should contain child email');
        $this->assertCount(2, $emails, 'Should have 2 emails total');
    }

    /**
     * Test deduplication between sources
     *
     * Scénario: Une adresse commune à une liste et à sa sous-liste ne figure qu'une fois
     *   Étant donné une liste et sa sous-liste qui ont une adresse en commun
     *   Quand on établit la liste des adresses
     *   Alors l'adresse commune n'y figure qu'une fois
     *   Et les autres adresses y figurent toutes
     */
    public function testTextualList_WithDuplicateEmailsAcrossSources_Deduplicates()
    {
        // Create parent list with duplicate email
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_DUP');
        $this->addExternalEmails($parent_id, ['duplicate@example.com', 'unique@example.com']);

        // Create child list with same duplicate email
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_DUP');
        $this->addExternalEmails($child_id, ['duplicate@example.com', 'child@example.com']);

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // Resolve emails
        $emails = $this->model->textual_list($parent_id);

        // Should deduplicate
        $this->assertCount(3, $emails, 'Should have 3 unique emails');
        $this->assertContains('duplicate@example.com', $emails);
        $this->assertContains('unique@example.com', $emails);
        $this->assertContains('child@example.com', $emails);

        // Count occurrences of duplicate email (should be 1)
        $duplicate_count = 0;
        foreach ($emails as $email) {
            if ($email === 'duplicate@example.com') {
                $duplicate_count++;
            }
        }
        $this->assertEquals(1, $duplicate_count, 'Duplicate email should appear only once');
    }

    /**
     * Test detailed_list() with sublists
     *
     * Scénario: Le détail d'une liste indique la sous-liste d'origine d'une adresse
     *   Étant donné une liste dont une adresse provient d'une sous-liste
     *   Quand on consulte le détail de la liste
     *   Alors le nom de la sous-liste est indiqué comme origine de l'adresse
     */
    public function testDetailedList_WithSublists_IncludesMetadata()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_DETAIL');

        // Create child list with name
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_DETAIL');
        $this->addExternalEmails($child_id, ['child@example.com']);

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // Resolve emails with metadata
        $emails = $this->model->detailed_list($parent_id);

        // Should have 1 email
        $this->assertCount(1, $emails, 'Should have 1 email');

        // Check metadata
        $email_item = $emails[0];
        $this->assertEquals('child@example.com', $email_item['email'], 'Email should match');
        $this->assertStringContainsString('sublist:', $email_item['source'], 'Source should indicate sublist');
        $this->assertStringContainsString('TEST_RESOLUTION_CHILD_DETAIL', $email_item['source'], 'Source should include list name');
    }

    /**
     * Regression test: names from a sublist's external emails must be
     * preserved when the sublist is resolved through the parent list
     * (detailed_list() used to fall back to textual_list() for sublists,
     * which strips names).
     *
     * Scénario: Le nom d'un destinataire est conservé à travers une sous-liste
     *   Étant donné une sous-liste qui contient une adresse avec le nom de la personne
     *   Quand on consulte le détail de la liste qui l'inclut
     *   Alors le nom de la personne y figure
     */
    public function testDetailedList_WithSublists_PreservesNames()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_NAMES');

        // Create child list with a named external email
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_NAMES');
        $this->addExternalEmailsWithNames($child_id, [
            ['email' => 'named@example.com', 'name' => 'Jean Dupont']
        ]);

        // The name must appear when the child list is viewed directly
        $child_emails = $this->model->detailed_list($child_id);
        $this->assertCount(1, $child_emails);
        $this->assertEquals('Jean Dupont', $child_emails[0]['name'], 'Name should be present on the child list');

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // The name must still appear when resolved indirectly through the parent
        $parent_emails = $this->model->detailed_list($parent_id);
        $this->assertCount(1, $parent_emails);
        $this->assertEquals('named@example.com', $parent_emails[0]['email']);
        $this->assertEquals('Jean Dupont', $parent_emails[0]['name'], 'Name from sublist must not be lost when resolved via parent list');
    }

    /**
     * Test count_members() with sublists
     *
     * Scénario: Les destinataires d'une sous-liste sont comptés
     *   Étant donné une liste vide qui contient une sous-liste de trois adresses
     *   Quand on compte ses destinataires
     *   Alors le total est de trois
     */
    public function testCountMembers_WithSublists_CountsCorrectly()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_COUNT');

        // Create child list with 3 emails
        $child_id = $this->createTestList('TEST_RESOLUTION_CHILD_COUNT');
        $this->addExternalEmails($child_id, [
            'count1@example.com',
            'count2@example.com',
            'count3@example.com'
        ]);

        // Add sublist relationship
        $this->model->add_sublist($parent_id, $child_id);

        // Count members
        $count = $this->model->count_members($parent_id);

        $this->assertEquals(3, $count, 'Should count 3 members from sublist');
    }

    /**
     * Test deduplication: raw count vs deduplicated count
     *
     * Scénario: Une adresse commune à deux sous-listes ne figure qu'une fois
     *   Étant donné une liste dont les deux sous-listes ont une adresse en commun
     *   Quand on établit la liste des adresses
     *   Alors l'adresse commune n'y figure qu'une fois
     */
    public function testTextualList_DeduplicationAcrossSublists_ReducesCount()
    {
        // Create parent list
        $parent_id = $this->createTestList('TEST_RESOLUTION_PARENT_DEDUP');

        // Create 2 child lists with overlapping emails
        $child1_id = $this->createTestList('TEST_RESOLUTION_CHILD_DEDUP1');
        $this->addExternalEmails($child1_id, ['overlap@example.com', 'unique1@example.com']);

        $child2_id = $this->createTestList('TEST_RESOLUTION_CHILD_DEDUP2');
        $this->addExternalEmails($child2_id, ['overlap@example.com', 'unique2@example.com']);

        // Add sublist relationships
        $this->model->add_sublist($parent_id, $child1_id);
        $this->model->add_sublist($parent_id, $child2_id);

        // Resolve emails
        $emails = $this->model->textual_list($parent_id);

        // Raw count would be 4 (2 + 2), but deduplicated should be 3
        $this->assertCount(3, $emails, 'Should deduplicate to 3 unique emails');
        $this->assertContains('overlap@example.com', $emails);
        $this->assertContains('unique1@example.com', $emails);
        $this->assertContains('unique2@example.com', $emails);
    }

    /**
     * Test textual_list() returns emails sorted alphabetically (case-insensitive)
     *
     * Scénario: Les adresses d'une liste sont classées par ordre alphabétique
     *   Étant donné une liste dont les adresses ont été ajoutées dans le désordre
     *   Quand on établit la liste des adresses
     *   Alors elles sont dans l'ordre alphabétique, sans tenir compte des majuscules
     */
    public function testTextualList_ReturnsEmailsSortedAlphabetically()
    {
        $list_id = $this->createTestList('TEST_RESOLUTION_SORT_TEXTUAL');
        $this->addExternalEmails($list_id, [
            'zebra@example.com',
            'Alice@example.com',
            'monkey@example.com',
            'bravo@example.com',
        ]);

        $emails = $this->model->textual_list($list_id);

        $this->assertEquals(
            ['Alice@example.com', 'bravo@example.com', 'monkey@example.com', 'zebra@example.com'],
            $emails,
            'Emails should be sorted alphabetically case-insensitively'
        );
    }

    /**
     * Test detailed_list() returns emails sorted alphabetically (case-insensitive)
     *
     * Scénario: Le détail d'une liste est classé par ordre alphabétique
     *   Étant donné une liste dont les adresses sans nom ont été ajoutées dans le désordre
     *   Quand on consulte le détail de la liste
     *   Alors les adresses sont dans l'ordre alphabétique
     */
    public function testDetailedList_ReturnsEmailsSortedAlphabetically()
    {
        $list_id = $this->createTestList('TEST_RESOLUTION_SORT_DETAILED');
        $this->addExternalEmails($list_id, [
            'zebra@example.com',
            'Alice@example.com',
            'monkey@example.com',
            'bravo@example.com',
        ]);

        $emails = $this->model->detailed_list($list_id);
        $ordered = array_column($emails, 'email');

        // detailed_list() normalizes emails to lowercase
        $this->assertEquals(
            ['alice@example.com', 'bravo@example.com', 'monkey@example.com', 'zebra@example.com'],
            $ordered,
            'Emails should be sorted alphabetically case-insensitively'
        );
    }

    /**
     * Test detailed_list() sorts by name when known, falling back to email
     * when no name is available (single unified sort key)
     *
     * Scénario: Le détail d'une liste est classé par nom, ou par adresse sans nom
     *   Étant donné une liste où certaines adresses ont un nom et d'autres non
     *   Quand on consulte le détail de la liste
     *   Alors les destinataires sont classés par leur nom quand il est connu, sinon par leur adresse
     */
    public function testDetailedList_SortsByNameWhenAvailable_FallsBackToEmail()
    {
        $list_id = $this->createTestList('TEST_RESOLUTION_SORT_BY_NAME');
        $this->addExternalEmailsWithNames($list_id, [
            ['email' => 'yankee@example.com', 'name' => 'Charlie'],
            ['email' => 'alpha@example.com', 'name' => ''],
            ['email' => 'bravo@example.com', 'name' => 'Bob'],
            ['email' => 'delta@example.com', 'name' => ''],
        ]);

        $emails = $this->model->detailed_list($list_id);
        $ordered = array_column($emails, 'email');

        // Sort key per entry: name if known, else email
        // -> 'alpha@example.com', 'Bob', 'Charlie', 'delta@example.com'
        $this->assertEquals(
            ['alpha@example.com', 'bravo@example.com', 'yankee@example.com', 'delta@example.com'],
            $ordered,
            'Named entries should sort by name; unnamed entries should sort by email, in a single interleaved order'
        );
    }
}
