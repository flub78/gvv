<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Base_club.php';

/*
 * Base fournie par l'opérateur pour un nouveau club (lot 4 multi-clubs,
 * étape 4) : règles d'acceptation, d'après ce que l'utilisateur de la base en
 * voit. La lecture d'une vraie base est vérifiée par
 * application/tests/mysql/BaseClubMysqlTest.php.
 *
 * @feature Hébergement multi-clubs
 */
class BaseClubTest extends TestCase
{
    private function base()
    {
        return array('hostname' => 'localhost', 'username' => 'abbeville_gvv',
            'password' => 'secret', 'database' => 'abbeville_gvv');
    }

    /**
     * Scénario: Une base vide et réservée au club est acceptée
     *   Étant donné une base créée par l'opérateur pour un nouveau club
     *   Et dont l'utilisateur ne voit qu'elle
     *   Et qui ne contient aucune table
     *   Quand l'opérateur l'indique pour le club
     *   Alors la base est acceptée
     */
    public function testEmptyDedicatedDatabaseIsAccepted()
    {
        $this->assertSame(array(), Base_club::erreurs_acces($this->base()));
        $this->assertSame(array(), Base_club::erreurs_base($this->base(), array('information_schema', 'abbeville_gvv'), 0));
    }

    /**
     * Scénario: Une base partagée avec un autre club est refusée
     *   Étant donné une base dont l'utilisateur voit aussi la base d'un autre club
     *   Quand l'opérateur l'indique pour un nouveau club
     *   Alors la base est refusée en citant la base de l'autre club
     */
    public function testDatabaseWhoseUserSeesAnotherDatabaseIsRefused()
    {
        $erreurs = Base_club::erreurs_base($this->base(), array('information_schema', 'abbeville_gvv', 'autreclub_gvv'), 0);
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString('autreclub_gvv', $erreurs[0]);
    }

    /**
     * Scénario: Une base qui contient déjà des tables est refusée
     *   Étant donné une base qui contient déjà des tables
     *   Quand l'opérateur l'indique pour un nouveau club
     *   Alors la base est refusée parce qu'elle n'est pas vide
     */
    public function testNonEmptyDatabaseIsRefused()
    {
        $erreurs = Base_club::erreurs_base($this->base(), array('information_schema', 'abbeville_gvv'), 3);
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString("n'est pas vide", $erreurs[0]);
    }

    /**
     * Scénario: Une base inaccessible à son utilisateur est refusée
     *   Étant donné un utilisateur qui n'a aucun droit sur la base indiquée
     *   Quand l'opérateur indique cette base pour un nouveau club
     *   Alors la base est refusée parce que l'utilisateur n'y a pas accès
     */
    public function testDatabaseNotVisibleToItsUserIsRefused()
    {
        $erreurs = Base_club::erreurs_base($this->base(), array('information_schema'), 0);
        $this->assertCount(1, $erreurs);
        $this->assertStringContainsString("n'a pas accès", $erreurs[0]);
    }

    /**
     * Scénario: Un accès incomplet est refusé avant toute connexion
     *   Étant donné un accès à une base dont le nom n'est pas indiqué
     *   Quand l'opérateur l'indique pour un nouveau club
     *   Alors la base est refusée en citant le nom manquant
     */
    public function testIncompleteAccessIsRefused()
    {
        $base = $this->base();
        unset($base['database']);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('database manquant');
        Base_club::verifier_nouvelle($base);
    }
}
