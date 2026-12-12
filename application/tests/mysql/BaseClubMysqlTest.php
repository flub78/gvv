<?php

use PHPUnit\Framework\TestCase;

require_once APPPATH . 'libraries/Base_club.php';

/*
 * Base fournie par l'opérateur pour un nouveau club (lot 4 multi-clubs,
 * étape 4), lue sur le serveur MySQL. Les tests ne font que lire : ils
 * utilisent la base du club servi par les tests, qui n'est pas vide.
 *
 * @feature Hébergement multi-clubs
 */
class BaseClubMysqlTest extends TestCase
{
    /** Accès à la base du club servi par les tests */
    private function base_du_club()
    {
        $db = get_instance()->db;
        return array('hostname' => $db->hostname, 'username' => $db->username,
            'password' => $db->password, 'database' => $db->database);
    }

    /**
     * Scénario: La base d'un club existant n'est pas acceptée pour un nouveau club
     *   Étant donné un club en service, dont la base contient ses données
     *   Quand l'opérateur indique cette base pour un nouveau club
     *   Alors la base est refusée parce qu'elle n'est pas vide
     */
    public function testDatabaseOfExistingClubIsRefused()
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("n'est pas vide");
        Base_club::verifier_nouvelle($this->base_du_club());
    }

    /**
     * Scénario: Une base dont le mot de passe est faux est refusée
     *   Étant donné l'accès à une base avec un mot de passe erroné
     *   Quand l'opérateur l'indique pour un nouveau club
     *   Alors la base est refusée parce que la connexion est impossible
     *   Et le mot de passe n'apparaît pas dans le message
     */
    public function testWrongPasswordIsRefusedWithoutDisclosingIt()
    {
        $base = $this->base_du_club();
        $base['password'] = 'faux-' . bin2hex(random_bytes(6));
        try {
            Base_club::verifier_nouvelle($base);
            $this->fail('un mot de passe faux aurait dû être refusé');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('connexion impossible', $e->getMessage());
            $this->assertStringNotContainsString($base['password'], $e->getMessage());
        }
    }
}
