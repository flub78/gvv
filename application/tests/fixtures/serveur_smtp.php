<?php
/**
 * Serveur SMTP minimal pour les tests : n'envoie rien, refuse une adresse et
 * note les destinataires acceptés. Écoute sur 127.0.0.1, sur un port libre
 * qu'il affiche, et s'arrête seul après 30 secondes sans connexion.
 *
 * Usage : php serveur_smtp.php <journal> <adresse refusée>
 */
if (PHP_SAPI !== 'cli') exit;
list(, $journal, $refusee) = $argv;
$serveur = stream_socket_server('tcp://127.0.0.1:0');
echo substr(strrchr(stream_socket_get_name($serveur, false), ':'), 1), "\n";

while ($client = @stream_socket_accept($serveur, 30)) {
    fwrite($client, "220 test\r\n");
    $message = false;
    while (($ligne = fgets($client)) !== false) {
        $ligne = rtrim($ligne, "\r\n");
        if ($message) {
            if ($ligne === '.') {
                $message = false;
                fwrite($client, "250 ok\r\n");
            }
        } elseif (preg_match('/^RCPT TO:<(.*)>$/', $ligne, $m)) {
            if ($m[1] === $refusee) {
                fwrite($client, "550 refuse\r\n");
            } else {
                file_put_contents($journal, $m[1] . "\n", FILE_APPEND);
                fwrite($client, "250 ok\r\n");
            }
        } elseif ($ligne === 'DATA') {
            $message = true;
            fwrite($client, "354 ok\r\n");
        } elseif ($ligne === 'QUIT') {
            fwrite($client, "221 fin\r\n");
            break;
        } else {
            fwrite($client, "250 ok\r\n");
        }
    }
    fclose($client);
}
