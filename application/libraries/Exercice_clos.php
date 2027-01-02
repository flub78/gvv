<?php
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

/**
 * Refus de toucher à une écriture d'une période close. Le message est
 * traduit et peut être présenté à l'utilisateur.
 */
class Exercice_clos extends RuntimeException
{
    /** Date de gel AAAA-MM-JJ */
    public $date_gel;
    public $section_id;
    /** Écriture existante visée, NULL pour une création */
    public $ecriture_id;

    public function __construct($message, $date_gel, $section_id,
        $ecriture_id = NULL)
    {
        parent::__construct($message);
        $this->date_gel = $date_gel;
        $this->section_id = $section_id;
        $this->ecriture_id = $ecriture_id;
    }
}

/**
 * Opération sur plusieurs écritures, annulée parce qu'une au moins est
 * refusée.
 */
class Ecritures_refusees extends RuntimeException
{
    /** identifiant d'écriture => motif, traduit */
    public $refus;

    public function __construct(array $refus)
    {
        parent::__construct(implode("\n", $refus));
        $this->refus = $refus;
    }
}
