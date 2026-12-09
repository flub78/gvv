<?php
/**
 *    GVV Gestion vol à voile
 *    Copyright (C) 2011  Philippe Boissel & Frédéric Peignot
 *
 *    This program is free software: you can redistribute it and/or modify
 *    it under the terms of the GNU General Public License as published by
 *    the Free Software Foundation, either version 3 of the License, or
 *    (at your option) any later version.
 *
 *    This program is distributed in the hope that it will be useful,
 *    but WITHOUT ANY WARRANTY; without even the implied warranty of
 *    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *    GNU General Public License for more details.
 *
 *    You should have received a copy of the GNU General Public License
 *    along with this program.  If not, see <http://www.gnu.org/licenses/>.
 *
 * Déplacement des fichiers d'un club hors de la racine web, et son annulation
 * (conception multi-clubs détaillée §1.6 phase 4, opération serveur 001).
 *
 * Indépendant de CodeIgniter : le script bin/gvv_storage_move.php fournit ce
 * qui touche à la base, aux sauvegardes et au serveur web (fonctions de
 * rappel), et les tests travaillent sur une arborescence temporaire.
 *
 * Les fichiers sont copiés, jamais déplacés par rename() : la source reste
 * intacte jusqu'à la bascule, et un arrêt avant elle ne laisse rien à
 * réparer. Les sources ne sont supprimées qu'après la bascule, et seulement
 * si elles n'ont pas changé depuis leur copie.
 */
if (!defined('BASEPATH'))
    exit('No direct script access allowed');

require_once __DIR__ . '/Gvv_storage.php';

class Gvv_storage_move {

    const OK = 0;
    /** Contrôle préalable refusé : rien n'a été fait */
    const REFUS = 1;
    /** Arrêt avant la bascule : la situation d'origine est rétablie */
    const ARRET = 2;
    /** Bascule faite, mais des fichiers sources ont changé et sont restés */
    const RESTES = 3;
    /** Bascule faite, mais le contrôle en ligne a échoué : maintenance maintenue */
    const CONTROLE = 4;

    /** Protections des anciens répertoires, suivies par git : jamais déplacées */
    private static $protections = array('.htaccess', 'index.html');

    /** Images publiques propres au club dans assets/images */
    const IMAGES_DU_CLUB = '#^(vd_carousel/(?!README\.md$)[^/]+|(avion|planeur)_(mois|machine)_\d{4}\.png)$#';

    private $code;
    private $donnees;
    private $club;
    private $racines_web;
    private $annuler;
    private $a_blanc;
    private $sauvegarde;
    private $references;
    private $controle_en_ligne;
    private $sortie;

    /** Vrai si le contrôle en ligne a échoué : la maintenance reste active */
    private $maintenance_maintenue = false;

    /** Fichiers créés par cette exécution, supprimés en cas d'arrêt */
    private $crees = array();
    /** Répertoires créés par cette exécution */
    private $repertoires_crees = array();

    /**
     * @param array $p
     *   code              : racine du code (répertoire de index.php)
     *   root              : racine des données (absolue, existante)
     *   club              : identifiant du club
     *   racines_web       : chemins réels servis par le serveur web
     *   rollback          : vrai pour annuler le déplacement
     *   dry_run           : vrai pour seulement décrire ce qui serait fait
     *   sauvegarde        : callable(): bool, sauvegarde complète
     *   references        : callable(array|null $pointeur): int|null, nombre
     *                       de références en base qui ne pointent sur aucun
     *                       fichier quand les fichiers sont à l'emplacement
     *                       décrit par $pointeur (null : emplacement historique)
     *   controle_en_ligne : callable(array $exemples): string[], erreurs
     *   sortie            : callable(string), messages
     */
    public function __construct(array $p) {
        $this->code = rtrim(realpath($p['code']) ?: $p['code'], '/');
        $this->donnees = rtrim((string) $p['root'], '/');
        $this->club = (string) $p['club'];
        $this->racines_web = isset($p['racines_web']) ? $p['racines_web'] : array();
        $this->annuler = !empty($p['rollback']);
        $this->a_blanc = !empty($p['dry_run']);
        $this->sauvegarde = isset($p['sauvegarde']) ? $p['sauvegarde'] : null;
        $this->references = isset($p['references']) ? $p['references'] : null;
        $this->controle_en_ligne = isset($p['controle_en_ligne']) ? $p['controle_en_ligne'] : null;
        $this->sortie = isset($p['sortie']) ? $p['sortie'] : function ($m) { echo $m, "\n"; };
    }

    /**
     * @return int code de retour (constantes de la classe)
     */
    public function executer() {
        $erreurs = $this->controles_prealables();
        if ($erreurs) {
            foreach ($erreurs as $erreur) {
                $this->dire("REFUS : $erreur");
            }
            return self::REFUS;
        }

        $transferts = $this->transferts();
        $nombre = 0;
        $taille = 0;
        foreach ($transferts as $t) {
            $nombre += count($t['fichiers']);
            $taille += array_sum($t['fichiers']);
            $this->dire(sprintf('%-8s %6d fichier(s) %10s  %s -> %s', $t['type'], count($t['fichiers']),
                self::octets(array_sum($t['fichiers'])), $t['source'], $t['destination']));
        }
        $pointeur_ok = $this->pointeur() === $this->pointeur_vise();

        if ($nombre === 0 && $pointeur_ok) {
            $this->dire($this->annuler ? 'Rien à faire : les fichiers sont déjà à leur emplacement historique.'
                : 'Rien à faire : les fichiers sont déjà dans la racine de données.');
            if ($this->verrou()) {
                $this->dire('Le mode maintenance est actif (une exécution précédente l\'a peut-être maintenu) : '
                    . 'levez-le depuis l\'administration une fois l\'instance vérifiée.');
            }
            return self::OK;
        }
        if ($this->a_blanc) {
            $introuvables = $this->introuvables($this->pointeur_source());
            if ($introuvables !== null) {
                $this->dire("$introuvables référence(s) en base ne pointent déjà sur aucun fichier : leur nombre doit être le même après l'opération.");
            }
            $this->dire("À blanc : $nombre fichier(s), " . self::octets($taille) . ', rien n\'a été modifié.');
            return self::OK;
        }
        $libre = @disk_free_space($this->annuler ? $this->code : $this->donnees);
        if ($libre !== false && $libre < $taille) {
            $this->dire('REFUS : espace libre insuffisant (' . self::octets($libre) . ' pour ' . self::octets($taille) . ')');
            return self::REFUS;
        }

        $verrou_avant = $this->verrou();
        try {
            $this->verrouiller(true);
        } catch (RuntimeException $e) {
            $this->dire('REFUS : ' . $e->getMessage());
            return self::REFUS;
        }
        $this->dire('Mode maintenance activé. Suspendez les tâches planifiées de l\'instance pendant l\'opération.');
        try {
            return $this->deplacer($transferts);
        } finally {
            if (!$this->maintenance_maintenue) {
                try {
                    $this->verrouiller($verrou_avant);
                    $this->dire($verrou_avant ? 'Mode maintenance laissé actif (il l\'était avant).' : 'Mode maintenance levé.');
                } catch (RuntimeException $e) {
                    $this->dire('ATTENTION : ' . $e->getMessage() . ' Levez-le depuis l\'administration une fois l\'instance vérifiée.');
                }
            }
        }
    }

    private function deplacer(array $transferts) {
        if ($this->sauvegarde) {
            $this->dire('Sauvegarde complète de la base et des fichiers...');
            if (!call_user_func($this->sauvegarde)) {
                $this->dire('ARRÊT : la sauvegarde a échoué, rien n\'a été déplacé.');
                return self::ARRET;
            }
        }

        // Jusqu'à la bascule comprise, toute erreur (copie, base, écriture de
        // paths.php) arrête avant que les sources ne soient touchées
        try {
            $resultat = $this->copier_et_basculer();
        } catch (Throwable $e) {
            $this->dire('ARRÊT : ' . $e->getMessage());
            $this->defaire();
            $this->dire('Les copies sont supprimées, les fichiers d\'origine n\'ont pas été touchés.');
            return self::ARRET;
        }
        if ($resultat === null) {
            return self::ARRET;
        }
        list($copies, $transferts) = $resultat;

        $restes = $this->supprimer_sources($copies, $transferts);

        if ($this->controle_en_ligne) {
            $erreurs = call_user_func($this->controle_en_ligne, $this->exemples($copies));
            if ($erreurs) {
                foreach ($erreurs as $erreur) {
                    $this->dire("CONTRÔLE EN LIGNE : $erreur");
                }
                $this->maintenance_maintenue = true;
                $this->dire('Mode maintenance maintenu. Corrigez, ou annulez avec la même commande suivie de '
                    . ($this->annuler ? 'rien (relancez sans --rollback)' : '--rollback') . '.');
                return self::CONTROLE;
            }
            $this->dire('Contrôle en ligne réussi.');
        }

        if ($restes) {
            foreach ($restes as $reste) {
                $this->dire("RESTÉ : $reste (modifié ou créé pendant l'opération)");
            }
            $this->dire('Relancez la même commande pour traiter les fichiers restés.');
            return self::RESTES;
        }
        $this->dire($this->annuler ? 'Annulation terminée : les fichiers sont à leur emplacement historique.'
            : 'Déplacement terminé : les fichiers sont hors de la racine web.');
        return self::OK;
    }

    /**
     * Copie, vérification et bascule.
     *
     * @return array|null [copies, transferts] ; null si un écart a arrêté
     *                    l'opération (copies déjà supprimées)
     * @throws Throwable erreur avant ou pendant la bascule
     */
    private function copier_et_basculer() {
        // Inventaire avant, après la sauvegarde qui vient d'ajouter ses fichiers
        $transferts = $this->transferts();
        $introuvables_avant = $this->introuvables($this->pointeur_source());

        // Copie, avec l'empreinte de ce qui a été lu
        $copies = array();
        foreach ($transferts as $t) {
            foreach ($t['fichiers'] as $relatif => $taille) {
                $copies[] = $this->copier($t, $relatif);
            }
        }

        // Inventaire après, comparé
        $ecarts = array();
        foreach ($copies as $c) {
            if (!is_file($c['destination']) || hash_file('sha256', $c['destination']) !== $c['empreinte']) {
                $ecarts[] = $c['destination'];
            }
        }
        $introuvables_apres = $this->introuvables($this->pointeur_vise());
        if ($introuvables_avant !== $introuvables_apres) {
            $ecarts[] = "références introuvables en base : $introuvables_avant avant, $introuvables_apres après";
        }
        if ($ecarts) {
            foreach ($ecarts as $ecart) {
                $this->dire("ÉCART : $ecart");
            }
            $this->dire('ARRÊT avant la bascule : les copies sont supprimées, les fichiers d\'origine n\'ont pas été touchés.');
            $this->defaire();
            return null;
        }
        $this->dire(count($copies) . ' fichier(s) copiés et vérifiés'
            . ($introuvables_avant === null ? '.' : ", $introuvables_avant référence(s) introuvable(s) en base avant comme après."));

        $this->basculer();
        return array($copies, $transferts);
    }

    // ------------------------------------------------------------------
    // Contrôles préalables
    // ------------------------------------------------------------------

    private function controles_prealables() {
        $erreurs = array();
        if (!preg_match(Gvv_storage::CLUB_PATTERN, $this->club)) {
            $erreurs[] = "identifiant de club invalide « {$this->club} » (minuscules, chiffres et tirets, 32 caractères au plus)";
        }
        if ($this->donnees === '' || $this->donnees[0] !== '/') {
            $erreurs[] = 'la racine des données doit être un chemin absolu';
            return $erreurs;
        }
        $reelle = realpath($this->donnees);
        if ($reelle === false || !is_dir($reelle)) {
            $erreurs[] = "la racine des données {$this->donnees} n'existe pas : créez-la avec le groupe du serveur web "
                . "(par exemple : sudo install -d -o \$USER -g www-data -m 2770 {$this->donnees})";
            return $erreurs;
        }
        foreach (array_merge(array($this->code), $this->racines_web) as $racine) {
            $racine = realpath($racine) ?: $racine;
            if (self::sous($reelle, $racine) || self::sous($racine, $reelle)) {
                $erreurs[] = "la racine des données $reelle est dans $racine, ou la contient : elle doit être hors du code et de la racine web";
            }
        }
        if (!is_writable($reelle)) {
            $erreurs[] = "la racine des données $reelle n'est pas accessible en écriture à l'utilisateur qui lance le script";
        }
        $perms = fileperms($reelle);
        if (!($perms & 0020)) {
            $erreurs[] = "le groupe de $reelle (celui du serveur web) n'a pas le droit d'écriture";
        }
        $open_basedir = ini_get('open_basedir');
        if ($open_basedir !== '' && $open_basedir !== false) {
            $dans = false;
            foreach (explode(PATH_SEPARATOR, $open_basedir) as $autorise) {
                if ($autorise !== '' && self::sous($reelle, rtrim(realpath($autorise) ?: $autorise, '/'))) {
                    $dans = true;
                }
            }
            if (!$dans) {
                $erreurs[] = "la racine des données n'est pas dans l'open_basedir de PHP ($open_basedir)";
            }
        }

        $pointeur = $this->pointeur();
        if ($pointeur !== null && $pointeur !== $this->pointeur_vise_donnees()) {
            $erreurs[] = 'application/config/paths.php désigne déjà une autre racine ou un autre club ('
                . $pointeur['data_root'] . ', ' . $pointeur['club'] . ')';
        }
        if ($this->annuler && $pointeur === null && !is_dir($this->club_dir())) {
            $erreurs[] = 'rien à annuler : pas de paths.php et pas de répertoire ' . $this->club_dir();
        }
        if (!is_file($this->program())) {
            $erreurs[] = 'application/config/program.php est introuvable : le mode maintenance ne peut pas être activé';
        } elseif ($this->verrou() === null) {
            $erreurs[] = 'le paramètre locked est absent de application/config/program.php';
        } elseif (!is_writable($this->program())) {
            $erreurs[] = 'application/config/program.php n\'est pas modifiable : le mode maintenance ne peut pas être activé';
        }
        if (!is_writable(dirname($this->fichier_pointeur()))) {
            $erreurs[] = 'application/config/ n\'est pas modifiable : paths.php ne peut pas y être écrit ou supprimé';
        }
        if ($erreurs) {
            return $erreurs;
        }

        // Sources lisibles et répertoires sources modifiables (suppression après la bascule)
        foreach ($this->transferts() as $t) {
            foreach ($t['fichiers'] as $relatif => $taille) {
                $chemin = $t['source'] . '/' . $relatif;
                if (!is_readable($chemin)) {
                    $erreurs[] = "fichier illisible : $chemin";
                } elseif (!is_writable(dirname($chemin))) {
                    $erreurs[] = 'répertoire non modifiable : ' . dirname($chemin);
                }
                if (count($erreurs) >= 20) {
                    $erreurs[] = '... (liste tronquée)';
                    return $erreurs;
                }
            }
        }
        return array_values(array_unique($erreurs));
    }

    // ------------------------------------------------------------------
    // Inventaire
    // ------------------------------------------------------------------

    /**
     * Répertoires à transférer et fichiers qu'ils contiennent.
     *
     * @return array[] type, source, destination, journaux, fichiers (relatif => taille)
     */
    private function transferts() {
        $club = $this->club_dir();
        $transferts = array();
        // La configuration propre au club ne sort de la racine du code qu'au lot 3
        foreach (array('uploads', 'tmp', 'backups', 'storage', 'public', 'logs') as $type) {
            $historique = $this->code . '/' . Gvv_storage::historique($type);
            // Les restaurations transitent par tmp/restore
            $donnees = "$club/$type" . ($type === 'tmp' ? '/restore' : '');
            if ($this->annuler) {
                $source = $donnees;
                $destination = $historique;
            } else {
                $source = $historique;
                $destination = $donnees;
            }
            $transferts[] = array(
                'type' => $type,
                'source' => $source,
                'destination' => $destination,
                'journaux' => $type === 'logs',
                'fichiers' => $this->fichiers($source, $this->filtre($type)),
            );
        }
        return $transferts;
    }

    /**
     * Fichiers d'un ancien répertoire qui appartiennent au club. Au retour,
     * tout ce que contient la racine de données revient.
     *
     * @return callable|null filtre sur le chemin relatif, null : tout
     */
    private function filtre($type) {
        if ($this->annuler) {
            return null;
        }
        if ($type === 'uploads') {
            return function ($r) { return strpos($r, 'restore/') !== 0; };
        }
        if ($type === 'public') {
            return function ($r) { return (bool) preg_match(Gvv_storage_move::IMAGES_DU_CLUB, $r); };
        }
        return null;
    }

    /**
     * Fichiers d'un répertoire, hors protections, relatif => taille.
     */
    private function fichiers($racine, $filtre) {
        $fichiers = array();
        if (!is_dir($racine)) {
            return $fichiers;
        }
        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($racine, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY);
        foreach ($iterateur as $fichier) {
            if ($fichier->isDir() || in_array($fichier->getFilename(), self::$protections, true)) {
                continue;
            }
            $relatif = substr($fichier->getPathname(), strlen($racine) + 1);
            if ($filtre !== null && !$filtre($relatif)) {
                continue;
            }
            $fichiers[$relatif] = $fichier->isLink() ? 0 : $fichier->getSize();
        }
        ksort($fichiers);
        return $fichiers;
    }

    private function introuvables($pointeur) {
        return $this->references ? call_user_func($this->references, $pointeur) : null;
    }

    // ------------------------------------------------------------------
    // Copie et suppression
    // ------------------------------------------------------------------

    /**
     * Copie un fichier ; l'empreinte est celle des octets lus.
     *
     * @return array type, relatif, source, destination, empreinte, taille, journal, cree
     */
    private function copier(array $t, $relatif) {
        $source = $t['source'] . '/' . $relatif;
        $destination = $t['destination'] . '/' . $relatif;
        if (is_link($source)) {
            throw new RuntimeException("lien symbolique non pris en charge : $source");
        }

        if (file_exists($destination)) {
            // Exécution reprise : une copie identique est conservée telle quelle
            $empreinte = hash_file('sha256', $source);
            if (hash_file('sha256', $destination) !== $empreinte) {
                throw new RuntimeException("$destination existe déjà avec un contenu différent de $source");
            }
            return array('type' => $t['type'], 'relatif' => $relatif, 'source' => $source,
                'destination' => $destination, 'empreinte' => $empreinte,
                'taille' => filesize($source), 'journal' => $t['journaux'], 'cree' => false);
        }

        $this->creer_repertoire(dirname($destination));
        $temporaire = $destination . '.gvvmove';
        $entree = @fopen($source, 'rb');
        $sortie = @fopen($temporaire, 'xb');
        if (!$entree || !$sortie) {
            if ($entree) {
                fclose($entree);
            }
            throw new RuntimeException("copie impossible de $source vers $destination");
        }
        $this->crees[] = $temporaire;
        $contexte = hash_init('sha256');
        $taille = 0;
        while (!feof($entree)) {
            $bloc = fread($entree, 1048576);
            if ($bloc === false) {
                break;
            }
            if ($bloc === '') {
                continue;
            }
            if (fwrite($sortie, $bloc) !== strlen($bloc)) {
                fclose($entree);
                fclose($sortie);
                throw new RuntimeException("écriture incomplète de $destination (disque plein ?)");
            }
            hash_update($contexte, $bloc);
            $taille += strlen($bloc);
        }
        fclose($entree);
        if (!fclose($sortie) || !rename($temporaire, $destination)) {
            throw new RuntimeException("écriture impossible de $destination");
        }
        array_pop($this->crees);
        $this->crees[] = $destination;
        @touch($destination, filemtime($source));
        $this->droits($destination, 0660);
        return array('type' => $t['type'], 'relatif' => $relatif, 'source' => $source,
            'destination' => $destination, 'empreinte' => hash_final($contexte),
            'taille' => $taille, 'journal' => $t['journaux'], 'cree' => true);
    }

    /** Arrêt avant la bascule : supprime ce que cette exécution a créé */
    private function defaire() {
        foreach (array_reverse($this->crees) as $fichier) {
            @unlink($fichier);
        }
        foreach (array_reverse($this->repertoires_crees) as $repertoire) {
            @rmdir($repertoire);
        }
        $this->crees = array();
        $this->repertoires_crees = array();
    }

    /**
     * Après la bascule : supprime les sources inchangées depuis leur copie.
     * Un journal qui a grandi reçoit dans sa copie la fin écrite entre-temps.
     *
     * @return string[] fichiers restés à leur place
     */
    private function supprimer_sources(array $copies, array $transferts) {
        $restes = array();
        foreach ($copies as $c) {
            if (!is_file($c['source'])) {
                continue;
            }
            clearstatcache(true, $c['source']);
            $taille = filesize($c['source']);
            if ($taille === $c['taille'] && hash_file('sha256', $c['source']) === $c['empreinte']) {
                unlink($c['source']);
            } elseif ($c['journal'] && $taille > $c['taille'] && $this->debut_identique($c)) {
                $this->ajouter_fin($c);
                unlink($c['source']);
            } else {
                $restes[] = $c['source'];
            }
        }
        // Fichiers apparus pendant l'opération
        foreach ($transferts as $t) {
            foreach ($this->fichiers($t['source'], $this->filtre($t['type'])) as $relatif => $taille) {
                $chemin = $t['source'] . '/' . $relatif;
                if (!in_array($chemin, $restes, true)) {
                    $restes[] = $chemin;
                }
            }
            $this->supprimer_repertoires_vides($t['source']);
        }
        if ($this->annuler) {
            // Le répertoire du club ne contient plus que des répertoires vides
            $this->supprimer_repertoires_vides($this->club_dir());
            @rmdir($this->club_dir());
            @rmdir(dirname($this->club_dir()));
        }
        return $restes;
    }

    private function debut_identique(array $c) {
        $contexte = hash_init('sha256');
        $entree = fopen($c['source'], 'rb');
        $reste = $c['taille'];
        while ($reste > 0 && !feof($entree)) {
            $bloc = fread($entree, (int) min(1048576, $reste));
            hash_update($contexte, $bloc);
            $reste -= strlen($bloc);
        }
        fclose($entree);
        return hash_final($contexte) === $c['empreinte'];
    }

    private function ajouter_fin(array $c) {
        $entree = fopen($c['source'], 'rb');
        fseek($entree, $c['taille']);
        $sortie = fopen($c['destination'], 'ab');
        stream_copy_to_stream($entree, $sortie);
        fclose($entree);
        fclose($sortie);
    }

    /** Supprime les répertoires vides sous $racine, sauf $racine elle-même */
    private function supprimer_repertoires_vides($racine) {
        if (!is_dir($racine)) {
            return;
        }
        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($racine, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($iterateur as $entree) {
            if ($entree->isDir() && !$entree->isLink()) {
                @rmdir($entree->getPathname());
            }
        }
    }

    // ------------------------------------------------------------------
    // Bascule, maintenance, pointeur
    // ------------------------------------------------------------------

    private function basculer() {
        $fichier = $this->fichier_pointeur();
        if ($this->annuler) {
            if (is_file($fichier) && !@unlink($fichier)) {
                throw new RuntimeException("suppression impossible de $fichier : GVV utiliserait encore la racine de données");
            }
            $this->dire('Bascule : paths.php supprimé, GVV utilise de nouveau les emplacements historiques.');
        } else {
            $temporaire = $fichier . '.' . getmypid() . '.tmp';
            $contenu = "<?php\n// Écrit par bin/gvv_storage_move.php le " . date('c') . "\n"
                . "// Voir application/config/paths.example.php\n"
                . 'return ' . var_export($this->pointeur_vise_donnees(), true) . ";\n";
            if (file_put_contents($temporaire, $contenu) === false) {
                throw new RuntimeException("écriture impossible de $temporaire");
            }
            chmod($temporaire, 0644);
            if (!@rename($temporaire, $fichier)) {
                @unlink($temporaire);
                throw new RuntimeException("écriture impossible de $fichier : GVV utiliserait encore les emplacements historiques");
            }
            $this->dire("Bascule : paths.php écrit, GVV utilise " . $this->club_dir() . '.');
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
        $this->dire('Si opcache.validate_timestamps vaut 0 sur ce serveur, rechargez PHP-FPM maintenant.');
    }

    private function program() {
        return $this->code . '/application/config/program.php';
    }

    /** @return bool|null valeur de locked, null si absente */
    private function verrou() {
        $contenu = @file_get_contents($this->program());
        if ($contenu === false || !preg_match("/\\\$config\['locked'\]\s*=\s*(TRUE|FALSE)\s*;/i", $contenu, $m)) {
            return null;
        }
        return strtoupper($m[1]) === 'TRUE';
    }

    /**
     * Active ou lève le mode maintenance. program.php est remplacé d'un bloc :
     * une écriture interrompue ne le laisse jamais tronqué.
     *
     * @throws RuntimeException program.php n'a pas pu être modifié
     */
    private function verrouiller($actif) {
        $fichier = $this->program();
        $echec = 'application/config/program.php n\'a pas pu être modifié : le mode maintenance n\'a pas pu être '
            . ($actif ? 'activé.' : 'levé.');
        $contenu = @file_get_contents($fichier);
        if ($contenu === false) {
            throw new RuntimeException($echec);
        }
        $nouveau = preg_replace("/(\\\$config\['locked'\]\s*=\s*)(TRUE|FALSE)(\s*;)/i",
            '${1}' . ($actif ? 'TRUE' : 'FALSE') . '${3}', $contenu);
        if ($nouveau === $contenu) {
            return;
        }
        $temporaire = $fichier . '.' . getmypid() . '.tmp';
        if (@file_put_contents($temporaire, $nouveau) !== strlen($nouveau)) {
            @unlink($temporaire);
            throw new RuntimeException($echec);
        }
        @chmod($temporaire, fileperms($fichier) & 0777);
        if (!@rename($temporaire, $fichier)) {
            @unlink($temporaire);
            throw new RuntimeException($echec);
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($fichier, true);
        }
    }

    private function fichier_pointeur() {
        return $this->code . '/application/config/paths.php';
    }

    /** Contenu de paths.php, ou null s'il n'existe pas */
    private function pointeur() {
        $fichier = $this->fichier_pointeur();
        if (!is_file($fichier)) {
            return null;
        }
        $lu = include $fichier;
        if (!is_array($lu) || !isset($lu['data_root'], $lu['club'])) {
            return array('data_root' => '(paths.php invalide)', 'club' => '');
        }
        return array('data_root' => rtrim(realpath($lu['data_root']) ?: $lu['data_root'], '/'), 'club' => $lu['club']);
    }

    private function pointeur_vise_donnees() {
        return array('data_root' => rtrim(realpath($this->donnees) ?: $this->donnees, '/'), 'club' => $this->club);
    }

    /** Pointeur une fois l'opération faite */
    private function pointeur_vise() {
        return $this->annuler ? null : $this->pointeur_vise_donnees();
    }

    private function pointeur_source() {
        return $this->annuler ? $this->pointeur_vise_donnees() : null;
    }

    private function club_dir() {
        return (realpath($this->donnees) ?: $this->donnees) . '/clubs/' . $this->club;
    }

    // ------------------------------------------------------------------
    // Utilitaires
    // ------------------------------------------------------------------

    private function creer_repertoire($repertoire) {
        if (is_dir($repertoire)) {
            return;
        }
        $this->creer_repertoire(dirname($repertoire));
        if (!@mkdir($repertoire) && !is_dir($repertoire)) {
            throw new RuntimeException("impossible de créer $repertoire");
        }
        $this->repertoires_crees[] = $repertoire;
        $this->droits($repertoire, $this->annuler ? 0775 : Gvv_storage::DIR_MODE);
    }

    /**
     * Droits du groupe du serveur web : dans la racine de données, le groupe
     * de la racine (le bit setgid le propage aux répertoires créés).
     */
    private function droits($chemin, $mode) {
        if ($this->annuler) {
            @chmod($chemin, is_dir($chemin) ? 0775 : 0664);
            return;
        }
        @chgrp($chemin, filegroup(realpath($this->donnees)));
        @chmod($chemin, $mode);
    }

    /**
     * Un fichier déplacé par type servi autrefois par une URL directe :
     * type => chemin relatif à la racine du code avant le déplacement.
     */
    private function exemples(array $copies) {
        $exemples = array();
        foreach ($copies as $c) {
            if (in_array($c['type'], array('uploads', 'backups', 'public'), true) && !isset($exemples[$c['type']])) {
                $exemples[$c['type']] = Gvv_storage::historique($c['type']) . '/' . $c['relatif'];
            }
        }
        return $exemples;
    }

    private static function sous($chemin, $racine) {
        $racine = rtrim($racine, '/');
        return $chemin === $racine || strpos($chemin, $racine . '/') === 0;
    }

    private static function octets($n) {
        $unites = array('o', 'Ko', 'Mo', 'Go', 'To');
        $i = 0;
        while ($n >= 1024 && $i < count($unites) - 1) {
            $n /= 1024;
            $i++;
        }
        return round($n, 1) . ' ' . $unites[$i];
    }

    private function dire($message) {
        call_user_func($this->sortie, $message);
    }
}
