<?php

/**
 * Section propre à un test, avec ses comptes et ses écritures, créée par des
 * requêtes directes et entièrement supprimée à la fin. À utiliser avec
 * ComptesDeTest, dont il reprend la base et le préfixe.
 */
trait SectionDeTest
{
    private $sections = array();

    private function creer_section($suffixe = '')
    {
        $this->db->insert('sections',
            array('nom' => $this->prefixe . $suffixe));
        return $this->sections[] = (int) $this->db->insert_id();
    }

    private function creer_compte_section($section, $codec,
        array $champs = array())
    {
        $this->db->insert('comptes', array_merge(array(
            'nom' => $this->prefixe . $codec, 'codec' => $codec, 'actif' => 1,
            'saisie_par' => 'phpunit', 'club' => $section), $champs));
        return (int) $this->db->insert_id();
    }

    /** Écriture enregistrée directement, même dans un exercice clos */
    private function ecrire($date, $debit, $credit, $montant,
        array $champs = array())
    {
        $club = $this->db->where('id', $debit)->get('comptes')->row()->club;
        $this->db->insert('ecritures', array_merge(array(
            'annee_exercise' => substr($date, 0, 4),
            'date_creation' => $date, 'date_op' => $date,
            'compte1' => $debit, 'compte2' => $credit, 'montant' => $montant,
            'description' => $this->prefixe, 'saisie_par' => 'phpunit',
            'gel' => 0, 'club' => $club), $champs));
        return (int) $this->db->insert_id();
    }

    private function geler($section, $date)
    {
        $this->db->insert('clotures', array('section' => $section,
            'date' => $date, 'description' => $this->prefixe));
        return (int) $this->db->insert_id();
    }

    /** Écritures de la section, sans les dates d'audit */
    private function ecritures_de($section)
    {
        return $this->db->query('SELECT id, date_op, compte1, compte2,'
            . ' montant, description, num_cheque, gel, club, achat'
            . ' FROM ecritures WHERE club = ' . (int) $section
            . ' ORDER BY id')->result_array();
    }

    private function nombre_ecritures($section)
    {
        return count($this->ecritures_de($section));
    }

    /** À appeler à la fin du test, même en cas d'échec */
    private function supprimer_sections()
    {
        foreach ($this->sections as $section) {
            $comptes = "(SELECT id FROM comptes WHERE club = $section)";
            $this->db->query('DELETE FROM ecritures WHERE club = ' . $section
                . " OR compte1 IN $comptes OR compte2 IN $comptes");
            foreach (array('achats', 'comptes', 'produits') as $table) {
                $this->db->query("DELETE FROM $table WHERE club = $section");
            }
            foreach (array('clotures_historique', 'clotures') as $table) {
                $this->db->query(
                    "DELETE FROM $table WHERE section = $section");
            }
            $this->db->query('DELETE FROM user_roles_per_section'
                . " WHERE section_id = $section");
            $this->db->query("DELETE FROM sections WHERE id = $section");
        }
        $this->sections = array();
    }
}
