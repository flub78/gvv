<?php

/**
 * @feature Newsletter
 */

use PHPUnit\Framework\TestCase;

/**
 * Tests du cycle de relecture de la veille : analyse des réponses email,
 * tri et enregistrement des remarques, décisions, report et reprise,
 * email de transmission, commentaires de l'administrateur et brouillon
 * annoté, consignes de modification pour l'agent, différences entre versions.
 *
 * Les lignes créées et les pièces jointes conservées sont supprimées.
 */
class NewsletterReviewCycleTest extends TestCase
{
    private $CI;
    private $dir;
    private $files;
    private $cycle;
    private $nl;

    protected function setUp(): void
    {
        $this->CI = &get_instance();
        $this->CI->load->database();
        if (!$this->CI->db->table_exists('newsletter_annotations')) {
            $this->markTestSkipped('Migration 182 non appliquée');
        }
        require_once APPPATH . 'libraries/Newsletter_files.php';
        require_once APPPATH . 'libraries/Newsletter_review_cycle.php';
        $this->CI->load->model('newsletter_model');
        $this->CI->load->model('newsletter_reviews_model');
        $this->CI->load->model('newsletter_annotations_model');
        $this->dir   = sys_get_temp_dir() . '/gvv_nl_cycle_' . uniqid();
        $this->files = new Newsletter_files(array('base_path' => $this->dir));
        $this->cycle = new Newsletter_review_cycle();

        $id = $this->CI->newsletter_model->create(array(
            'title' => 'ZZTest cycle relecture', 'period_start' => '1990-02-01', 'period_end' => '1990-02-28',
        ));
        $this->CI->newsletter_model->transition($id, 'reviewing');
        $this->nl = $this->CI->newsletter_model->get($id);
    }

    protected function tearDown(): void
    {
        if ($this->nl) {
            $this->CI->db->query("DELETE FROM newsletter_reviews WHERE reviewer_email LIKE 'zztest_%@example.invalid'");
            $this->CI->db->query('DELETE FROM newsletter_annotations WHERE newsletter_id = ' . (int) $this->nl['id']);
            $this->CI->db->query("DELETE FROM newsletters WHERE title LIKE 'ZZTest cycle relecture%'");
        }
        if ($this->dir && is_dir($this->dir)) {
            $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
                                                RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) { $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname()); }
            rmdir($this->dir);
        }
    }

    private function reply($from, $subject, $body, $message_id, $extra_parts = ''): string
    {
        $boundary = 'zzb' . md5($message_id);
        return "Message-ID: $message_id\r\nFrom: \"Relecteur Test\" <$from>\r\nSubject: $subject\r\n"
            . "MIME-Version: 1.0\r\nContent-Type: multipart/mixed;\r\n boundary=\"$boundary\"\r\n\r\n"
            . "--$boundary\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: quoted-printable\r\n\r\n"
            . quoted_printable_encode($body) . "\r\n"
            . $extra_parts
            . "--$boundary--\r\n";
    }

    private function tag(): string
    {
        return Newsletter_review_cycle::reference_tag($this->nl['id'], 1);
    }

    // ── Références et adresses ────────────────────────────────────────────

    /**
     * Scénario: La réponse d'un relecteur est rattachée au bon brouillon
     *   Étant donné un message de relecture dont l'objet porte la référence du brouillon
     *   Quand un relecteur y répond
     *   Alors l'édition et la version concernées sont reconnues
     *   Et un message sans référence n'est rattaché à aucune édition
     */
    public function test_reference_round_trip(): void
    {
        $subject = 'RE: [Veille] Brouillon (v3) ' . Newsletter_review_cycle::reference_tag(42, 3);
        $this->assertSame(array('newsletter_id' => 42, 'version' => 3), Newsletter_review_cycle::parse_reference($subject));
        $this->assertNull(Newsletter_review_cycle::parse_reference('RE: autre sujet'));
    }

    /**
     * Scénario: La liste des relecteurs accepte plusieurs façons de séparer les adresses
     *   Étant donné une liste d'adresses séparées par des virgules, des points-virgules ou des retours à la ligne
     *   Quand on lit cette liste
     *   Alors chaque adresse valide est retenue une seule fois
     *   Et les adresses invalides sont écartées
     */
    public function test_parse_addresses(): void
    {
        $this->assertSame(array('a@example.com', 'b@example.com'),
            Newsletter_review_cycle::parse_addresses("A@example.com; b@example.com,\n pas-une-adresse, a@example.com"));
    }

    /**
     * Scénario: Le message envoyé aux relecteurs suit le modèle choisi par le club
     *   Étant donné un modèle de message réglé par le club
     *   Quand on prépare le message pour un brouillon
     *   Alors la période, la version et la date limite de réponse y sont indiquées
     *   Et sans modèle réglé, un texte par défaut demande de signaler les informations manquantes et leur source
     */
    public function test_review_email_uses_template_and_reference(): void
    {
        $cfg = array('newsletter_review_subject' => 'Brouillon {period} v{version}',
                     'newsletter_review_body' => 'Réponse avant le {deadline}\nMerci', 'newsletter_smtp_from_name' => 'Veille');
        $mail = Newsletter_review_cycle::build_review_email($cfg, $this->nl, 2, '2026-10-26');
        $this->assertSame('Brouillon 01/02/1990 – 28/02/1990 v2 ' . Newsletter_review_cycle::reference_tag($this->nl['id'], 2), $mail['subject']);
        $this->assertSame("Réponse avant le 26/10/2026\nMerci", $mail['body']);
        $default = Newsletter_review_cycle::build_review_email(array(), $this->nl, 2, '2026-10-26');
        $this->assertStringContainsString('information qui aurait logiquement dû figurer', $default['body']);
        $this->assertStringContainsString('sa source', $default['body']);
        $this->assertSame(date('Y-m-d', strtotime('+2 days', mktime(12, 0, 0, 10, 24, 2026))),
                          Newsletter_review_cycle::deadline(2, mktime(12, 0, 0, 10, 24, 2026)));
    }

    // ── Analyse des emails ────────────────────────────────────────────────

    /**
     * Scénario: Seul le texte écrit par le relecteur est conservé
     *   Étant donné une réponse d'un relecteur qui recopie le message d'origine
     *   Quand on lit cette réponse
     *   Alors l'expéditeur est reconnu
     *   Et le message d'origine recopié est écarté
     */
    public function test_mail_parser_decodes_and_strips_quote(): void
    {
        $raw = $this->reply('ZZTest_A@Example.invalid', 'RE: x', "Corriger la date de l'AIC.\n\nLe 24/10/2026, Veille a écrit :\n> texte cité", '<p1@example.invalid>');
        $msg = Newsletter_mail_parser::parse($raw);
        $this->assertSame('zztest_a@example.invalid', $msg['from_email']);
        $this->assertSame('Relecteur Test', $msg['from_name']);
        $this->assertSame('<p1@example.invalid>', $msg['message_id']);
        $this->assertSame("Corriger la date de l'AIC.", Newsletter_mail_parser::strip_quoted($msg['text']));
    }

    /**
     * Scénario: Une réponse mise en forme est lue comme du texte
     *   Étant donné une réponse envoyée uniquement avec une mise en forme, dont l'objet contient des accents
     *   Quand on lit cette réponse
     *   Alors l'objet et le texte sont lisibles
     *   Et la citation du message d'origine est écartée
     */
    public function test_mail_parser_reads_html_only_and_encoded_subject(): void
    {
        $raw = "Message-ID: <h1@example.invalid>\nFrom: x@example.invalid\nSubject: =?UTF-8?B?" . base64_encode('Réponse ✓') . "?=\n"
            . "Content-Type: text/html; charset=UTF-8\n\n<p>Bonjour<br>Ajouter le REX</p><blockquote>cité</blockquote>";
        $msg = Newsletter_mail_parser::parse($raw);
        $this->assertSame('Réponse ✓', $msg['subject']);
        $this->assertStringContainsString('Ajouter le REX', $msg['text']);
        $this->assertStringNotContainsString('cité', $msg['text']);
    }

    // ── Tri des réponses ──────────────────────────────────────────────────

    /**
     * Scénario: La réponse d'un relecteur devient une remarque à traiter
     *   Étant donné un relecteur autorisé qui répond en joignant une photo
     *   Quand sa réponse est récupérée
     *   Alors une remarque en attente de décision est créée pour le tour de relecture en cours
     *   Et la photo est conservée avec la remarque
     *   Et la même réponse récupérée une seconde fois est ignorée
     */
    public function test_retained_reply_becomes_pending_suggestion_with_attachment(): void
    {
        $att = "--zzb" . md5('<r1@example.invalid>') . "\r\nContent-Type: image/png; name=\"photo piste.png\"\r\n"
             . "Content-Disposition: attachment; filename=\"photo piste.png\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
             . base64_encode('PNGDATA') . "\r\n";
        $raw = $this->reply('zztest_a@example.invalid', 'RE: Brouillon ' . $this->tag(), 'Ajouter la photo', '<r1@example.invalid>', $att);

        $r = $this->cycle->process_message($this->nl, $raw, array('zztest_a@example.invalid'), $this->files);
        $this->assertSame('retained', $r['status']);

        $s = $this->CI->newsletter_reviews_model->get($r['review_id']);
        $this->assertSame('en_attente', $s['decision']);
        $this->assertSame('Ajouter la photo', $s['content']);
        $this->assertSame((int) $this->nl['review_iteration'], (int) $s['iteration']);
        $this->assertSame(1, (int) $s['has_attachments']);
        $this->assertSame(array('photo_piste.png'), $this->files->list_reply_files($r['review_id']));
        $this->assertSame('PNGDATA', $this->files->read($this->files->reply_dir($r['review_id']) . 'photo_piste.png'));

        // Même message relu : ignoré comme déjà récupéré
        $again = $this->cycle->process_message($this->nl, $raw, array('zztest_a@example.invalid'), $this->files);
        $this->assertSame('ignored', $again['status']);
        $this->assertSame('déjà récupérée', $again['reason']);
    }

    /**
     * Scénario: Les réponses non autorisées, sans rapport ou vides sont écartées
     *   Étant donné une réponse d'un inconnu, un message sur un autre sujet et une réponse qui ne contient que la citation
     *   Quand ces messages sont récupérés
     *   Alors aucun ne crée de remarque
     */
    public function test_unauthorized_unrelated_and_empty_replies_are_not_saved(): void
    {
        $ok = array('zztest_a@example.invalid');
        $stranger = $this->cycle->process_message($this->nl,
            $this->reply('zztest_x@example.invalid', 'RE: ' . $this->tag(), 'spam', '<x1@example.invalid>'), $ok, $this->files);
        $this->assertSame('rejected', $stranger['status']);
        $this->assertSame('expéditeur non autorisé', $stranger['reason']);

        $other = $this->cycle->process_message($this->nl,
            $this->reply('zztest_a@example.invalid', 'Autre sujet', 'x', '<x2@example.invalid>'), $ok, $this->files);
        $this->assertSame('ignored', $other['status']);

        $empty = $this->cycle->process_message($this->nl,
            $this->reply('zztest_a@example.invalid', 'RE: ' . $this->tag(), "> seulement la citation", '<x3@example.invalid>'), $ok, $this->files);
        $this->assertSame('rejected', $empty['status']);

        $this->assertSame(array(), $this->CI->newsletter_reviews_model->get_for_newsletter($this->nl['id']));
    }

    // ── Décisions ─────────────────────────────────────────────────────────

    private function remark(string $content, string $msgid): int
    {
        $raw = $this->reply('zztest_a@example.invalid', 'RE: ' . $this->tag(), $content, $msgid);
        $r = $this->cycle->process_message($this->nl, $raw, array('zztest_a@example.invalid'), $this->files);
        $this->assertSame('retained', $r['status']);
        return (int) $r['review_id'];
    }

    /**
     * Scénario: Traiter une remarque, la reporter puis la reprendre dans une autre édition
     *   Étant donné une remarque en attente sur une édition
     *   Quand un administrateur la modifie, la reporte puis la reprend dans une autre édition
     *   Alors une modification sans texte est refusée
     *   Et la remarque reportée est proposée aux autres éditions mais pas à la sienne
     *   Et une fois reprise, elle est de nouveau en attente dans l'autre édition
     */
    public function test_decisions_postpone_and_take_back(): void
    {
        $m = $this->CI->newsletter_reviews_model;
        $id = $this->remark('Corriger le titre', '<d1@example.invalid>');

        $this->assertSame('modified_text_required', $m->decide($id, 'modifiee', '  '));
        $this->assertSame('invalid_decision', $m->decide($id, 'inconnue'));
        $this->assertTrue($m->decide($id, 'modifiee', 'Titre corrigé par l\'admin'));
        $this->assertSame(array($id), array_map('intval', array_column($m->get_accepted($this->nl['id'], $this->nl['review_iteration']), 'id')));

        // Toute remarque peut être reportée : elle reste rattachée à son édition
        // et elle est proposée à la reprise dans les autres éditions
        $this->assertTrue($m->decide($id, 'reportee'));
        $this->assertSame((int) $this->nl['id'], (int) $m->get($id)['newsletter_id']);
        $this->assertSame(array($id), array_map('intval', array_column($m->get_postponed_in_round($this->nl['id'], $this->nl['review_iteration']), 'id')));
        $this->assertContains($id, array_map('intval', array_column($m->get_postponed(), 'id')));
        $this->assertNotContains($id, array_map('intval', array_column($m->get_postponed($this->nl['id']), 'id')));
        $this->assertFalse($m->attach($id, $this->nl['id'], 1), 'pas de reprise dans sa propre édition');

        $other = $this->CI->newsletter_model->create(array(
            'title' => 'ZZTest cycle relecture suivante', 'period_start' => '1990-03-01', 'period_end' => '1990-03-31'));
        $this->assertTrue($m->attach($id, $other, 0));
        $this->assertSame('en_attente', $m->get($id)['decision']);
        $this->assertSame((int) $other, (int) $m->get($id)['newsletter_id']);
        $this->assertFalse($m->attach($id, $this->nl['id'], 1), 'une remarque reprise n\'est plus reportée');
    }

    // ── Commentaires et consignes de modification ─────────────────────────

    /**
     * Scénario: Les commentaires sont insérés sous le paragraphe concerné
     *   Étant donné un brouillon composé d'un titre, de paragraphes et d'une liste
     *   Quand on commente un paragraphe et la fin du texte
     *   Alors le premier commentaire suit immédiatement son paragraphe
     *   Et le second est placé à la fin
     */
    public function test_split_blocks_and_annotate(): void
    {
        $md = "# Titre\n\nPremier paragraphe\nsuite\n\n```\ncode\n\nencore du code\n```\n\n- a\n- b\n";
        $blocks = Newsletter_files::split_blocks($md);
        $this->assertSame(array("# Titre", "Premier paragraphe\nsuite", "```\ncode\n\nencore du code\n```", "- a\n- b"), $blocks);

        $annotated = Newsletter_files::annotate($md, array(
            array('block_index' => 1, 'label' => 'Commentaire du DTO', 'content' => "Le plafond à 400 ft\nsuffit"),
            array('block_index' => 9, 'label' => 'Note', 'content' => 'fin'),
        ));
        $this->assertStringContainsString("Premier paragraphe\nsuite\n\n> **Commentaire du DTO :** Le plafond à 400 ft\n> suffit\n\n```", $annotated);
        $this->assertStringEndsWith("- a\n- b\n\n> **Note :** fin\n", $annotated);
    }

    /**
     * Scénario: Les consignes de modification réunissent les commentaires et les remarques retenues
     *   Étant donné un commentaire et des remarques acceptée, modifiée, reportée et rejetée
     *   Quand on produit les consignes pour la version suivante
     *   Alors le commentaire et les remarques acceptée et modifiée sont à appliquer
     *   Et la remarque reportée est signalée comme telle
     *   Mais la remarque rejetée n'y figure pas
     */
    public function test_directives_contain_comments_and_retained_remarks_with_images(): void
    {
        $att = "--zzb" . md5('<i1@example.invalid>') . "\r\nContent-Type: image/png; name=\"piste.png\"\r\n"
             . "Content-Disposition: attachment; filename=\"piste.png\"\r\nContent-Transfer-Encoding: base64\r\n\r\n"
             . base64_encode('PNGDATA') . "\r\n";
        $raw = $this->reply('zztest_a@example.invalid', 'RE: ' . $this->tag(), 'Ajouter la photo de la piste', '<i1@example.invalid>', $att);
        $kept = $this->cycle->process_message($this->nl, $raw, array('zztest_a@example.invalid'), $this->files)['review_id'];
        $rejected = $this->remark('Remarque à rejeter', '<i2@example.invalid>');
        $modified = $this->remark('Texte du relecteur', '<i3@example.invalid>');
        $postponed = $this->remark('Article pour plus tard', '<i4@example.invalid>');
        $m = $this->CI->newsletter_reviews_model;
        $m->decide($kept, 'acceptee');
        $m->decide($rejected, 'rejetee');
        $m->decide($modified, 'modifiee', 'Texte de l\'administrateur');
        $m->decide($postponed, 'reportee');
        $remarks = array_merge($m->get_accepted($this->nl['id'], $this->nl['review_iteration']),
                               $m->get_postponed_in_round($this->nl['id'], $this->nl['review_iteration']));

        $draft = "# Lettre\n\nParagraphe sur les zones drones\n\nAutre paragraphe\n";
        $a = $this->CI->newsletter_annotations_model;
        $aid = $a->add(array('newsletter_id' => $this->nl['id'], 'version' => 2, 'block_index' => 1,
                             'anchor_text' => 'Paragraphe sur les zones drones', 'label' => 'Commentaire du DTO',
                             'content' => 'Le plafond à 400 ft'));
        $this->assertNotFalse($aid);
        $annotations = $a->get_for_version($this->nl['id'], 2);
        $this->assertCount(1, $annotations);
        $this->assertSame(array(), $a->get_for_version($this->nl['id'], 3));

        $d = Newsletter_review_cycle::build_directives($this->nl, 2, $draft, $annotations, $remarks, $this->files);
        $this->assertStringContainsString('version à produire : v3', $d['markdown']);
        $this->assertStringContainsString('« Paragraphe sur les zones drones »', $d['markdown']);
        $this->assertStringContainsString('> **Commentaire du DTO :** Le plafond à 400 ft', $d['markdown']);
        $this->assertStringContainsString('Ajouter la photo de la piste', $d['markdown']);
        $this->assertStringNotContainsString('Remarque à rejeter', $d['markdown']);
        $this->assertStringContainsString('### C1. APPLIQUER', $d['markdown']);
        $this->assertSame(3, substr_count($d['markdown'], '- Statut : **APPLIQUER**'), 'commentaire, remarque acceptée, remarque modifiée');
        $this->assertSame(1, substr_count($d['markdown'], '- Statut : **REPORTER**'));
        $this->assertRegExp("/REPORTER.*\\n\\nArticle pour plus tard/s", $d['markdown']);
        $this->assertRegExp("/Texte à appliquer[^\\n]*:\\n\\nTexte de l'administrateur\\n\\n[^\\n]*pour mémoire :\\n\\n> Texte du relecteur/", $d['markdown']);
        $img = 'remarque' . $kept . '_piste.png';
        $this->assertStringContainsString('](img/' . $img . ')', $d['markdown']);
        $this->assertSame(array($img), array_keys($d['images']));

        $zip = Newsletter_files::make_zip('consignes.md', $d['markdown'], $d['images']);
        $tmp = tempnam(sys_get_temp_dir(), 'zzt');
        file_put_contents($tmp, $zip);
        $z = new ZipArchive();
        $this->assertTrue($z->open($tmp));
        $this->assertSame('PNGDATA', $z->getFromName('img/' . $img));
        $this->assertSame($d['markdown'], $z->getFromName('consignes.md'));
        $z->close();
        unlink($tmp);

        $this->assertTrue($a->delete($aid));
    }

    /**
     * Scénario: Comparer deux versions d'un brouillon
     *   Étant donné deux versions qui diffèrent de quelques lignes
     *   Quand on les compare
     *   Alors les lignes supprimées, ajoutées et inchangées sont distinguées
     *   Et deux versions identiques ne montrent aucune différence
     */
    public function test_diff_lines(): void
    {
        $diff = Newsletter_files::diff_lines("a\nb\nc\nd", "a\nB\nc\nd\ne");
        $ops = array_map(function ($d) { return $d['op'] . $d['line']; }, $diff);
        $this->assertSame(array(' a', '-b', '+B', ' c', ' d', '+e'), $ops);
        $this->assertSame(array(' x'), array_map(function ($d) { return $d['op'] . $d['line']; }, Newsletter_files::diff_lines('x', 'x')));
    }

    // ── Robustesse de l'analyse des emails ────────────────────────────────

    /**
     * Scénario: Une remarque qui commence comme un en-tête de message est conservée
     *   Étant donné un relecteur dont la remarque commence par « De : »
     *   Quand on retire de sa réponse le message d'origine recopié
     *   Alors sa remarque est conservée en entier
     *   Et le message d'origine est écarté
     */
    public function test_strip_quoted_keeps_reviewer_lines_starting_with_de(): void
    {
        $text = "De : la DGAC, nouvel arrêté à citer.\nMerci\n\nDe : Veille <veille@example.invalid>\nEnvoyé : lundi 26 octobre 2026\nObjet : brouillon\n\ntexte cité";
        $this->assertSame("De : la DGAC, nouvel arrêté à citer.\nMerci", Newsletter_mail_parser::strip_quoted($text));
        $this->assertSame('Avis', Newsletter_mail_parser::strip_quoted("Avis\n---------- Forwarded message ---------\nFrom: x"));
    }

    /**
     * Scénario: Les réponses composées de plusieurs parties sont lues en entier
     *   Étant donné une réponse en deux parties de texte, avec une image dont le nom contient des accents
     *   Quand on lit cette réponse
     *   Alors les deux parties de texte sont réunies
     *   Et l'image garde son nom
     *   Et les informations de mise en forme n'apparaissent pas dans le texte
     */
    public function test_mail_parser_rfc2231_names_text_parts_and_html_styles(): void
    {
        $b = 'zzb2231';
        $raw = "Message-ID: <m2231@example.invalid>\nFrom: x@example.invalid\nSubject: s\n"
            . "Content-Type: multipart/mixed; boundary=\"$b\"\n\n"
            . "--$b\nContent-Type: text/plain; charset=UTF-8\n\nPremière partie\n"
            . "--$b\nContent-Type: image/png\nContent-Disposition: attachment;\n filename*0*=UTF-8''%C3%A9t%C3%A9;\n filename*1*=.png\nContent-Transfer-Encoding: base64\n\n" . base64_encode('PNG') . "\n"
            . "--$b\nContent-Type: text/plain; charset=UTF-8\n\nSeconde partie\n"
            . "--$b--\n";
        $msg = Newsletter_mail_parser::parse($raw);
        $this->assertSame("Première partie\n\nSeconde partie", $msg['text']);
        $this->assertSame('été.png', $msg['attachments'][0]['name']);

        $html = "Message-ID: <mhtml@example.invalid>\nFrom: x@example.invalid\nSubject: s\nContent-Type: text/html; charset=UTF-8\n\n"
              . "<html><head><style>p.MsoNormal { margin: 0 }</style></head><body><p>Ajouter le NOTAM</p></body></html>";
        $text = Newsletter_mail_parser::parse($html)['text'];
        $this->assertSame('Ajouter le NOTAM', trim($text));
    }

    /**
     * Scénario: Une réponse sans identifiant n'est pas enregistrée deux fois
     *   Étant donné une réponse de relecteur envoyée sans identifiant de message
     *   Quand elle est récupérée deux fois
     *   Alors elle est retenue la première fois
     *   Et elle est ignorée la seconde
     */
    public function test_reply_without_message_id_is_not_recorded_twice(): void
    {
        $raw = preg_replace('/^Message-ID: [^\r\n]*\r\n/', '', $this->reply('zztest_n@example.invalid', 'RE: ' . $this->tag(), 'Sans identifiant', '<x>'));
        $first = $this->cycle->process_message($this->nl, $raw, array('zztest_n@example.invalid'), $this->files);
        $this->assertSame('retained', $first['status']);
        $second = $this->cycle->process_message($this->nl, $raw, array('zztest_n@example.invalid'), $this->files);
        $this->assertSame('déjà récupérée', $second['reason']);
    }

    /**
     * Scénario: Une réponse tardive à la version précédente compte pour le tour en cours
     *   Étant donné une édition dont la deuxième version est en relecture
     *   Quand un relecteur a répondu à la première version avant l'envoi de la deuxième
     *   Alors sa remarque est retenue pour le tour de relecture en cours
     */
    public function test_late_reply_to_previous_version_is_kept_for_current_round(): void
    {
        // Version 2 transmise (tour 2) ; réponse au brouillon v1, datée d'avant cette transmission
        $sent = mktime(10, 0, 0, 10, 26, 2026);
        $this->CI->newsletter_model->update($this->nl['id'], array('review_sent_at' => date('Y-m-d H:i:s', $sent), 'review_iteration' => 2));
        $nl = $this->CI->newsletter_model->get($this->nl['id']);
        $late = 'Date: ' . date('r', $sent - 7200) . "\r\n"
              . $this->reply('zztest_d@example.invalid', 'RE: ' . $this->tag(), 'Toujours valable', '<d1@example.invalid>');
        $r = $this->cycle->process_message($nl, $late, array('zztest_d@example.invalid'), $this->files);
        $this->assertSame('retained', $r['status']);
        $this->assertSame(2, (int) $this->CI->newsletter_reviews_model->get($r['review_id'])['iteration']);
    }

    /**
     * Scénario: Deux pièces jointes de même nom sont toutes deux conservées
     *   Étant donné une réponse accompagnée de deux photos portant le même nom
     *   Quand cette réponse est récupérée
     *   Alors les deux photos sont conservées sous des noms différents
     */
    public function test_attachments_with_same_name_are_all_kept(): void
    {
        $b = 'zzb' . md5('<dup@example.invalid>');
        $part = "--$b\r\nContent-Type: image/png; name=\"photo.png\"\r\nContent-Disposition: attachment; filename=\"photo.png\"\r\n"
              . "Content-Transfer-Encoding: base64\r\n\r\n%s\r\n";
        $raw = $this->reply('zztest_p@example.invalid', 'RE: ' . $this->tag(), 'Deux photos', '<dup@example.invalid>',
                            sprintf($part, base64_encode('A')) . sprintf($part, base64_encode('B')));
        $r = $this->cycle->process_message($this->nl, $raw, array('zztest_p@example.invalid'), $this->files);
        $names = $this->files->list_reply_files($r['review_id']);
        sort($names);
        $this->assertSame(array('photo.png', 'photo_2.png'), $names);
    }
}
