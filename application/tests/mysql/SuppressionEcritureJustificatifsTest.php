<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Ce que deviennent les justificatifs quand on supprime une écriture : demandes
 * HTTP réelles du trésorier. Le test crée ses écritures, ses justificatifs et
 * leurs fichiers, dans un dossier à lui, et les supprime.
 *
 * @feature Comptabilité
 */
class SuppressionEcritureJustificatifsTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $dossier;
    private $comptes = array();
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->section = (int) $this->db->query(
            'SELECT MIN(id) AS id FROM sections WHERE id > 0')->row()->id;
        foreach (array('411', '706') as $codec) {
            $this->db->insert('comptes', array('nom' => $this->prefixe,
                'pilote' => $codec === '411' ? $this->prefixe : null,
                'codec' => $codec, 'actif' => 1, 'saisie_par' => 'phpunit',
                'club' => $this->section));
            $this->comptes[] = (int) $this->db->insert_id();
        }
        // Le serveur web, un autre utilisateur, doit pouvoir y supprimer
        $dossier = dirname($this->chemin('x'));
        $this->assertTrue(mkdir($dossier));
        $this->dossier = $dossier;
        chmod($this->dossier, 02770);
        $this->cookie = $this->connecter_role('tresorier');
    }

    protected function tearDown(): void
    {
        $this->db->query('DELETE FROM attachments WHERE'
            . " description LIKE '{$this->prefixe}%'");
        $this->db->where('metadata', $this->prefixe)
            ->delete('paiements_en_ligne');
        $this->db->where('description', $this->prefixe)->delete('ecritures');
        $this->db->where('description', $this->prefixe)->delete('achats');
        $this->db->where('nom', $this->prefixe)->delete('comptes');
        if ($this->dossier) {
            array_map('unlink', glob($this->dossier . '/*'));
            rmdir($this->dossier);
        }
        $this->supprimer_comptes();
    }

    private function chemin($nom)
    {
        return gvv_upload_path('attachments/' . $this->prefixe . "/$nom");
    }

    private function creer_ecriture(array $champs = array())
    {
        $this->db->insert('ecritures', array_merge(array(
            'annee_exercise' => date('Y'), 'date_creation' => date('Y-m-d'),
            'date_op' => date('Y-m-d'), 'compte1' => $this->comptes[0],
            'compte2' => $this->comptes[1], 'montant' => 12.34,
            'description' => $this->prefixe, 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->section), $champs));
        return (int) $this->db->insert_id();
    }

    /** Joint un justificatif et son fichier */
    private function joindre($id, $nom, $table = 'ecritures')
    {
        file_put_contents($this->chemin($nom), 'justificatif');
        $this->db->insert('attachments', array('referenced_table' => $table,
            'referenced_id' => (string) $id, 'club' => $this->section,
            'description' => $this->prefixe . $nom,
            'file' => 'uploads/attachments/' . $this->prefixe . "/$nom"));
    }

    /** Demande la suppression, en suivant les renvois comme un navigateur */
    private function supprimer($id)
    {
        $page = $this->url("compta/delete/$id");
        for ($n = 0; $n < 3; $n++) {
            $r = GvvTestHttp::post($page, array(), $this->cookie);
            if ($r['status'] !== 307) {
                break;
            }
            $page = $r['location'];
        }
        $this->assertContains($r['status'], array(302, 303), $r['body']);
    }

    private function existe($id)
    {
        return $this->db->where('id', $id)->count_all_results('ecritures') === 1;
    }

    /** Il ne reste que ces justificatifs, et que leurs fichiers */
    private function assertReste(array $noms)
    {
        clearstatcache();
        $this->assertSame($noms,
            array_map('basename', glob($this->dossier . '/*')), 'fichiers');
        $lignes = $this->db->query('SELECT description FROM attachments WHERE'
            . " description LIKE '{$this->prefixe}%' ORDER BY description")
            ->result_array();
        $this->assertSame($noms, array_map(function ($ligne) {
            return substr($ligne['description'], strlen($this->prefixe));
        }, $lignes), 'justificatifs');
    }

    /**
     * Scénario: Supprimer une écriture supprime ses justificatifs et leurs fichiers
     *   Étant donné une écriture avec deux justificatifs
     *   Et une autre écriture et un autre document, qui ont aussi les leurs
     *   Quand le trésorier supprime la première écriture
     *   Alors ses justificatifs et leurs fichiers sont supprimés
     *   Mais les autres justificatifs et leurs fichiers sont conservés
     */
    public function testDeletingAnEntryRemovesItsAttachmentsOnly()
    {
        $id = $this->creer_ecriture();
        $autre = $this->creer_ecriture();
        $this->joindre($id, 'a.txt');
        $this->joindre($id, 'b.txt');
        $this->joindre($autre, 'c.txt');
        $this->joindre($id, 'd.txt', 'autres_documents');

        $this->supprimer($id);

        $this->assertFalse($this->existe($id));
        $this->assertTrue($this->existe($autre));
        $this->assertReste(array('c.txt', 'd.txt'));
    }

    /**
     * Scénario: Un fichier déjà disparu n'empêche pas la suppression
     *   Étant donné une écriture avec deux justificatifs, dont l'un a perdu son fichier
     *   Quand le trésorier supprime l'écriture
     *   Alors l'écriture, les deux justificatifs et le fichier restant sont supprimés
     */
    public function testMissingFileDoesNotPreventDeletion()
    {
        $id = $this->creer_ecriture();
        $this->joindre($id, 'a.txt');
        $this->joindre($id, 'b.txt');
        unlink($this->chemin('a.txt'));

        $this->supprimer($id);

        $this->assertFalse($this->existe($id));
        $this->assertReste(array());
    }

    /**
     * Scénario: Une écriture qui ne peut pas être supprimée garde ses justificatifs
     *   Étant donné une écriture gelée, une écriture d'un exercice clos et une écriture réglée par un paiement en ligne, chacune avec un justificatif
     *   Quand le trésorier demande à les supprimer
     *   Alors les écritures, les justificatifs et leurs fichiers sont conservés
     */
    public function testRefusedDeletionKeepsAttachments()
    {
        $cloture = $this->db->query('SELECT MAX(date) AS d FROM clotures'
            . " WHERE section = {$this->section}")->row()->d;
        $ecritures = array('gelee' => $this->creer_ecriture(array('gel' => 1)),
            'payee' => $this->creer_ecriture());
        if ($cloture) {
            $ecritures['close'] = $this->creer_ecriture(array(
                'date_op' => $cloture,
                'annee_exercise' => substr($cloture, 0, 4)));
        }
        $this->db->insert('paiements_en_ligne', array('montant' => 12.34,
            'user_id' => $this->ids[0], 'plateforme' => 'helloasso',
            'ecriture_id' => $ecritures['payee'], 'club' => $this->section,
            'date_demande' => date('Y-m-d H:i:s'),
            'metadata' => $this->prefixe));
        ksort($ecritures);
        foreach ($ecritures as $nom => $id) {
            $this->joindre($id, $nom);
        }

        foreach ($ecritures as $nom => $id) {
            $this->supprimer($id);
            $this->assertTrue($this->existe($id), $nom);
        }
        $this->assertReste(array_keys($ecritures));
    }

    /**
     * Scénario: Supprimer un achat supprime les justificatifs de ses écritures
     *   Étant donné un achat facturé à un membre, avec un justificatif
     *   Quand le trésorier supprime l'écriture de cet achat
     *   Alors l'achat, l'écriture, le justificatif et son fichier sont supprimés
     */
    public function testDeletingAPurchaseRemovesAttachments()
    {
        $this->db->insert('achats', array('date' => date('Y-m-d'),
            'produit' => $this->prefixe, 'quantite' => 1, 'prix' => 12.34,
            'description' => $this->prefixe, 'pilote' => $this->prefixe,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        $achat = (int) $this->db->insert_id();
        $id = $this->creer_ecriture(array('achat' => $achat));
        $this->joindre($id, 'a.txt');

        $this->supprimer($id);

        $this->assertFalse($this->existe($id));
        $this->assertSame(0, $this->db->where('id', $achat)
            ->count_all_results('achats'));
        $this->assertReste(array());
    }
}
