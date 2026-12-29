<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Mot_de_passe.php';
require_once APPPATH . 'libraries/Renouvellement_mot_de_passe.php';
require_once __DIR__ . '/ComptesDeTest.php';

/**
 * Dépôt, remplacement et suppression d'un justificatif : fichiers envoyés à
 * GVV par HTTP. Le test crée l'écriture et supprime les justificatifs par
 * GVV, avec leurs fichiers.
 *
 * @feature Pièces jointes
 */
class JustificatifsDepotTest extends TestCase
{
    use ComptesDeTest {
        setUp as private preparer_comptes;
        tearDown as private supprimer_comptes;
    }

    private $section;
    private $ecriture;
    private $cookie;

    protected function setUp(): void
    {
        $this->preparer_comptes();
        $this->section = $this->premiere_section();
        $this->db->insert('ecritures', array('annee_exercise' => date('Y'),
            'date_creation' => date('Y-m-d'), 'date_op' => date('Y-m-d'),
            'compte1' => $this->creer_compte(null, '606'),
            'compte2' => $this->creer_compte(null, '512'), 'montant' => 12.34,
            'description' => $this->prefixe, 'gel' => 0,
            'saisie_par' => 'phpunit', 'club' => $this->section));
        $this->ecriture = (int) $this->db->insert_id();
        // Les justificatifs se relisent depuis la liste, réservée au bureau
        $this->cookie = $this->connecter_role('tresorier');
        $this->attribuer(end($this->ids), $this->db->where('nom', 'bureau')
            ->get('types_roles')->row()->id);
    }

    protected function tearDown(): void
    {
        foreach ($this->justificatifs() as $j) {
            $this->supprimer($j['id']);
        }
        $this->db->where('referenced_id', (string) $this->ecriture)
            ->where('referenced_table', 'ecritures')->delete('attachments');
        $this->db->where('id', $this->ecriture)->delete('ecritures');
        $this->supprimer_comptes();
    }

    private function modele($nom)
    {
        return APPPATH . "tests/data/attachments/$nom";
    }

    private function justificatifs()
    {
        return $this->db->where('referenced_id', (string) $this->ecriture)
            ->where('referenced_table', 'ecritures')->order_by('id')
            ->get('attachments')->result_array();
    }

    private function chemin(array $justificatif)
    {
        clearstatcache();
        return gvv_file_path('uploads', $justificatif['file']);
    }

    /** Dépose un fichier, ou remplace celui d'un justificatif */
    private function deposer($chemin, $nom, $id = null)
    {
        return GvvTestHttp::post_multipart(
            $this->url('attachments/formValidation/' . ($id ? 2 : 1)),
            array('referenced_table' => 'ecritures',
                'referenced_id' => $this->ecriture, 'club' => $this->section,
                'description' => $this->prefixe, 'original_id' => $id,
                'button' => 'Valider'),
            array('userfile' => array('path' => $chemin,
                'type' => 'application/octet-stream', 'filename' => $nom)),
            $this->cookie);
    }

    private function supprimer($id)
    {
        return GvvTestHttp::post($this->url("attachments/delete/$id"),
            array(), $this->cookie);
    }

    public static function documents()
    {
        return array(
            'document PDF' => array('documents/small_invoice_90kb.pdf', 'pdf'),
            'photo' => array('images/small_invoice_photo_640x480.jpg', 'jpg'),
            'tableau' => array('text/accounting_data_medium_300kb.csv', 'csv'),
        );
    }

    /**
     * Scénario: Joindre un document à une écriture puis le supprimer
     *   Étant donné un trésorier, membre du bureau, et une écriture
     *   Quand il y joint un document dont le nom contient des espaces
     *   Alors le document est conservé avec ceux de l'année et de la section
     *   Et il peut le relire
     *   Quand il le supprime
     *   Alors le justificatif et son fichier n'existent plus
     *
     * @dataProvider documents
     */
    public function testDocumentIsStoredThenDeleted($modele, $extension)
    {
        $this->deposer($this->modele($modele), "Facture du club.$extension");

        $justificatifs = $this->justificatifs();
        $this->assertCount(1, $justificatifs);
        $j = $justificatifs[0];
        $fichier = $this->chemin($j);
        $this->assertNotNull($fichier);
        $this->assertFileExists($fichier);
        $this->assertStringNotContainsString(' ', basename($fichier));
        $section = $this->db->where('id', $this->section)->get('sections')
            ->row()->nom;
        $this->assertStringContainsString('/' . date('Y') . '/'
            . str_replace(' ', '_', $section) . '/', $fichier);
        $r = $this->ouvrir("attachments/file/{$j['id']}", $this->cookie);
        $this->assertSame(200, $r['status']);
        $this->assertSame(md5_file($fichier), md5($r['body']));
        if ($extension !== 'jpg') {
            // Les photos sont allégées, les autres documents sont inchangés
            $this->assertFileEquals($this->modele($modele), $fichier);
        }

        $this->supprimer($j['id']);
        clearstatcache();
        $this->assertSame(array(), $this->justificatifs());
        $this->assertFileNotExists($fichier);
    }

    /**
     * Scénario: Deux documents de même nom sont conservés tous les deux
     *   Étant donné une écriture
     *   Quand le trésorier y joint deux documents de même nom
     *   Alors chacun garde son propre fichier
     */
    public function testSameNameDoesNotOverwrite()
    {
        foreach (array('pdf', 'csv') as $n => $contenu) {
            $this->deposer($this->modele(self::documents()[
                $n ? 'tableau' : 'document PDF'][0]), 'facture.pdf');
        }
        $chemins = array_map(array($this, 'chemin'), $this->justificatifs());
        $this->assertCount(2, array_unique(array_filter($chemins)));
    }

    /**
     * Scénario: Un fichier d'un type interdit n'est pas accepté
     *   Étant donné une écriture
     *   Quand le trésorier y joint un programme au lieu d'un document
     *   Alors rien n'est enregistré et le refus est affiché
     */
    public function testForbiddenFileIsRefused()
    {
        $r = $this->deposer($this->modele(self::documents()['tableau'][0]),
            'programme.php');
        $this->assertSame(200, $r['status']);
        $this->assertSame(array(), $this->justificatifs());
        $this->assertStringContainsString('text-danger', $r['body']);
    }

    /**
     * Scénario: Remplacer un justificatif dont le fichier a disparu
     *   Étant donné un justificatif dont le fichier n'existe plus
     *   Quand le trésorier envoie un nouveau document à la place
     *   Alors le justificatif contient le nouveau document
     */
    public function testReplacingAMissingFile()
    {
        $this->deposer($this->modele(self::documents()['tableau'][0]), 'a.csv');
        $j = $this->justificatifs()[0];
        $this->db->where('id', $j['id'])->update('attachments',
            array('file' => dirname($j['file']) . '/disparu.csv'));
        $ancien = $this->chemin($j);

        $this->deposer($this->modele(self::documents()['document PDF'][0]),
            'b.pdf', $j['id']);
        $nouveau = $this->justificatifs();
        $this->assertCount(1, $nouveau);
        $this->assertFileEquals(
            $this->modele(self::documents()['document PDF'][0]),
            $this->chemin($nouveau[0]));

        // GVV supprime le nouveau document et sa vignette ; le premier
        // fichier, détaché par le test, est supprimé par lui
        $this->supprimer($j['id']);
        unlink($ancien);
    }

    /**
     * Scénario: Remplacer une photo par un document PDF
     *   Étant donné un justificatif qui contient une photo
     *   Quand le trésorier envoie un document PDF à la place
     *   Alors le justificatif contient le document PDF
     *   Et la photo n'est pas conservée
     */
    public function testPhotoIsReplacedByAPdf()
    {
        $pdf = $this->modele(self::documents()['document PDF'][0]);
        $this->deposer($this->modele(self::documents()['photo'][0]), 'a.jpg');
        $avant = $this->justificatifs()[0];
        $photo = $this->chemin($avant);

        $this->deposer($pdf, 'b.pdf', $avant['id']);
        $apres = $this->justificatifs();
        $this->assertCount(1, $apres);
        $this->assertFileEquals($pdf, $this->chemin($apres[0]));
        $this->assertFileNotExists($photo);
    }

    /**
     * Scénario: Un fichier trop volumineux n'est pas accepté
     *   Étant donné une écriture
     *   Quand le trésorier y joint un fichier de plus de 20 Mo
     *   Alors rien n'est enregistré et le motif est affiché
     */
    public function testTooBigAFileIsRefused()
    {
        $gros = tempnam(sys_get_temp_dir(), 'gros');
        try {
            file_put_contents($gros, str_repeat("ligne;1\n", 21 * 1024 * 128));
            $r = $this->deposer($gros, 'gros.csv');
        } finally {
            unlink($gros);
        }
        $this->assertStringContainsString('plus gros que la taille autorisée',
            html_entity_decode($r['body'], ENT_QUOTES));
        $this->assertSame(array(), $this->justificatifs());
    }
}
