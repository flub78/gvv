<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once APPPATH . 'libraries/Transaction_metier.php';
require_once APPPATH . 'libraries/Cloture_refusee.php';

/**
 * Compare les photographies prises aux dates de gel aux soldes recalculés.
 * Un écart signale qu'un exercice clos a été altéré. Ne corrige rien.
 */
class Controle_clotures
{
    private $CI;

    public function __construct()
    {
        $this->CI = &get_instance();
        $this->CI->load->model('clotures_model');
    }

    /**
     * @param int|null $section toutes si vide
     * @return array clôtures en vigueur photographiées, chacune avec ses
     *     'ecarts' et leur 'empreinte'
     */
    public function controler($section = null)
    {
        $filtre = $section ? ' AND g.section = ' . (int) $section : '';
        $clotures = $this->CI->db->query('SELECT g.*, s.nom AS section_nom'
            . ' FROM clotures g JOIN sections s ON s.id = g.section'
            . " WHERE g.statut = 'en_vigueur' AND EXISTS (SELECT 1"
            . ' FROM clotures_soldes p WHERE p.cloture_id = g.id)' . $filtre
            . ' ORDER BY s.nom, g.date DESC, g.id DESC')->result_array();
        foreach ($clotures as &$cloture) {
            $cloture['ecarts'] = $this->ecarts($cloture);
            $cloture['empreinte'] = md5(serialize($cloture['ecarts']));
        }
        return $clotures;
    }

    private function ecarts(array $cloture)
    {
        $modele = $this->CI->clotures_model;
        return Clotures_model::differences(
            $modele->photographie($cloture['id']),
            $modele->soldes($cloture['section'], $cloture['date']));
    }

    /** Clôtures de la section dont les soldes ne sont plus conformes */
    public function non_conformes($section)
    {
        return array_values(array_filter($this->controler($section),
            function ($cloture) {
                return !empty($cloture['ecarts']);
            }));
    }

    /**
     * Accepte les écarts tels qu'ils ont été montrés à l'utilisateur.
     *
     * @param string $empreinte celle de controler()
     * @throws Cloture_refusee motif absent, ou écarts changés entre-temps
     */
    public function accepter($cloture_id, $empreinte, $motif)
    {
        $motif = Cloture_refusee::exiger_motif($motif);
        $modele = $this->CI->clotures_model;
        $ligne = $modele->get_by_id('id', $cloture_id);
        Transaction_metier::executer($this->CI->db,
            function () use ($modele, $ligne, $empreinte, $motif) {
                $modele->reserver_section($ligne ? $ligne['section'] : 0);
                foreach ($ligne ? $this->controler($ligne['section'])
                    : array() as $cloture) {
                    if ($cloture['id'] == $ligne['id'] && $cloture['ecarts']
                            && $cloture['empreinte'] === $empreinte) {
                        $modele->accepter_ecarts($cloture,
                            $cloture['ecarts'], $motif);
                        return;
                    }
                }
                throw new Cloture_refusee('ecarts_changes');
            });
    }
}
