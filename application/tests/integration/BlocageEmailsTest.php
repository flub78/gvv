<?php

/**
 * @feature Configuration
 */

use PHPUnit\Framework\TestCase;

/**
 * Blocage des e-mails d'un serveur d'essais. Un faux serveur de messagerie
 * local note les destinataires des messages qui partent réellement.
 */
class BlocageEmailsTest extends TestCase
{
    private $config;
    private $avant;
    private $journal;
    private $serveur;
    private $tuyaux = array();
    private $email;

    protected function setUp(): void
    {
        require_once BASEPATH . 'libraries/Email.php';
        require_once APPPATH . 'libraries/MY_Email.php';
        $this->config = get_instance()->config;
        $this->avant = $this->config->item('email_bloque');
        $this->journal = tempnam(sys_get_temp_dir(), 'zmail');
        $this->serveur = proc_open(array(PHP_BINARY,
            __DIR__ . '/../fixtures/serveur_smtp.php', $this->journal,
            'refus@example.org'), array(1 => array('pipe', 'w')),
            $this->tuyaux);
        $this->email = new MY_Email(array('protocol' => 'smtp',
            'smtp_host' => '127.0.0.1', 'smtp_timeout' => 5,
            'smtp_port' => (int) fgets($this->tuyaux[1]),
            'crlf' => "\r\n", 'newline' => "\r\n"));
    }

    protected function tearDown(): void
    {
        $this->config->set_item('email_bloque', $this->avant);
        proc_terminate($this->serveur);
        proc_close($this->serveur);
        unlink($this->journal);
    }

    private function envoyer($adresse, $malgre_blocage = FALSE)
    {
        $this->email->clear(TRUE);
        if ($malgre_blocage) {
            $this->email->ignorer_blocage();
        }
        $this->email->from('club@example.org', 'Club');
        $this->email->to($adresse);
        $this->email->subject('Réservation modifiée');
        $this->email->message('Bonjour');
        return $this->email->send();
    }

    /** Adresses des messages réellement partis */
    private function partis()
    {
        return file($this->journal, FILE_IGNORE_NEW_LINES);
    }

    /**
     * Scénario: Un serveur d'essais n'envoie aucun e-mail
     *   Étant donné un serveur où les e-mails sont bloqués
     *   Quand l'application envoie un e-mail à un membre
     *   Alors aucun message ne part
     *   Et l'application continue comme si l'envoi avait réussi
     */
    public function testNothingLeavesWhenBlocked()
    {
        $this->config->set_item('email_bloque', TRUE);

        $this->assertTrue($this->envoyer('membre@example.org'));

        $this->assertSame(array(), $this->partis());
    }

    /**
     * Scénario: Sans blocage, les e-mails partent normalement
     *   Étant donné un serveur où les e-mails ne sont pas bloqués
     *   Quand l'application envoie un e-mail à un membre
     *   Alors le message part à son adresse
     */
    public function testMessagesLeaveWhenNotBlocked()
    {
        $this->config->set_item('email_bloque', FALSE);

        $this->assertTrue($this->envoyer('membre@example.org'));

        $this->assertContains('membre@example.org', $this->partis());
    }

    /**
     * Scénario: L'essai du serveur d'envoi part malgré le blocage
     *   Étant donné un serveur où les e-mails sont bloqués
     *   Quand un administrateur vérifie le serveur d'envoi
     *   Alors son message de test part
     *   Mais l'e-mail suivant de l'application reste bloqué
     */
    public function testOnlyTheServerCheckIgnoresTheBlock()
    {
        $this->config->set_item('email_bloque', TRUE);

        $this->assertTrue($this->envoyer('admin@example.org', TRUE));
        $this->assertTrue($this->envoyer('membre@example.org'));

        $this->assertContains('admin@example.org', $this->partis());
        $this->assertNotContains('membre@example.org', $this->partis());
    }
}
