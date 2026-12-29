<?php

/**
 * @feature Formulaires
 */

use PHPUnit\Framework\TestCase;

/**
 * PHPUnit tests for Forms_field_parser (Lot 2-bis) — parses field descriptors
 * on demand from a page's HTML, replacing the form_fields table removed by
 * migration 166. Pure DOM parsing, no CodeIgniter dependency.
 */
class FormsFieldParserTest extends TestCase
{
    private $parser;

    protected function setUp(): void
    {
        require_once APPPATH . 'libraries/Forms_field_parser.php';
        $this->parser = new Forms_field_parser();
    }

    /**
     * Scénario: Un champ de formulaire est reconnu avec son libellé et son caractère obligatoire
     *   Étant donné un formulaire qui contient un champ de texte obligatoire avec un libellé
     *   Quand on analyse le formulaire
     *   Alors le champ est reconnu avec son libellé
     *   Et il est signalé comme obligatoire
     */
    public function testParsesTextInputWithLabelAndRequired()
    {
        $html = '<label for="nom">Nom du candidat</label>'
              . '<input type="text" id="nom" name="nom" required>';

        $fields = $this->parser->parse_fields($html);

        $this->assertCount(1, $fields);
        $this->assertSame('nom', $fields[0]['name']);
        $this->assertSame('Nom du candidat', $fields[0]['label']);
        $this->assertSame('text', $fields[0]['field_type']);
        $this->assertSame(1, $fields[0]['is_required']);
    }

    /**
     * Scénario: Un champ sans libellé est désigné par son nom
     *   Étant donné un formulaire qui contient un champ d'adresse email sans libellé
     *   Quand on analyse le formulaire
     *   Alors le nom du champ sert de libellé
     *   Et il est signalé comme facultatif
     */
    public function testFallsBackToNameWhenNoLabel()
    {
        $fields = $this->parser->parse_fields('<input type="email" name="courriel">');

        $this->assertSame('courriel', $fields[0]['label']);
        $this->assertSame('email', $fields[0]['field_type']);
        $this->assertSame(0, $fields[0]['is_required']);
    }

    /**
     * Scénario: Les éléments qui ne sont pas des réponses sont ignorés
     *   Étant donné un formulaire qui contient un champ de texte, des boutons et un champ caché
     *   Quand on analyse le formulaire
     *   Alors seul le champ de texte est retenu
     */
    public function testSkipsHiddenSubmitResetButtonAndImageInputs()
    {
        $html = '<input type="text" name="visible">'
              . '<input type="hidden" name="token">'
              . '<input type="submit" name="go" value="Envoyer">'
              . '<input type="reset" name="clear">'
              . '<input type="button" name="btn">'
              . '<input type="image" name="pic">';

        $fields = $this->parser->parse_fields($html);

        $this->assertCount(1, $fields);
        $this->assertSame('visible', $fields[0]['name']);
    }

    /**
     * Scénario: Un choix entre plusieurs réponses compte pour un seul champ
     *   Étant donné un formulaire où une question propose deux réponses au choix
     *   Quand on analyse le formulaire
     *   Alors la question est retenue une seule fois
     */
    public function testDedupesRepeatedNameKeepingFirstOccurrence()
    {
        $html = '<input type="radio" name="choix" value="a">'
              . '<input type="radio" name="choix" value="b">';

        $fields = $this->parser->parse_fields($html);

        $this->assertCount(1, $fields);
    }

    /**
     * Scénario: Les choix d'une liste déroulante sont reconnus
     *   Étant donné un formulaire avec une liste déroulante précédée d'une invitation à choisir
     *   Quand on analyse le formulaire
     *   Alors les choix possibles sont retenus
     *   Mais pas l'invitation à choisir
     */
    public function testExtractsSelectOptionsSkippingEmptyValue()
    {
        $html = '<select name="niveau">'
              . '<option value="">-- choisir --</option>'
              . '<option value="1">Débutant</option>'
              . '<option value="2">Confirmé</option>'
              . '</select>';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('select', $fields[0]['field_type']);
        $this->assertSame(array('Débutant', 'Confirmé'), $fields[0]['options']);
    }

    /**
     * Label extraction must survive the widget placeholder <img>/<br> markup
     * added by the substitution-image convention (Lot 2-bis, task #8) — the
     * visible text label is what remains after strip_tags(), same mechanism
     * used by Forms_renderer::inject_signature_widgets()/inject_subform_widgets().
     *
     * Scénario: Une zone de signature est reconnue avec son libellé
     *   Étant donné un formulaire qui contient une zone de signature obligatoire illustrée par une image
     *   Quand on analyse le formulaire
     *   Alors la signature est reconnue avec son libellé
     *   Et elle est signalée comme obligatoire
     */
    public function testSignatureWidgetLabelSurvivesPlaceholderImageMarkup()
    {
        $html = '<div data-gvv-type="signature" data-gvv-name="signature_membre" data-gvv-required="true">'
              . '<img src="/assets/images/forms-widgets/signature-placeholder.svg" alt="Zone de signature"><br>'
              . 'Signature du membre</div>';

        $fields = $this->parser->parse_fields($html);

        $this->assertCount(1, $fields);
        $this->assertSame('signature_membre', $fields[0]['name']);
        $this->assertSame('signature', $fields[0]['field_type']);
        $this->assertSame('Signature du membre', $fields[0]['label']);
        $this->assertSame(1, $fields[0]['is_required']);
    }

    /**
     * Scénario: Un formulaire complémentaire est reconnu avec son libellé
     *   Étant donné un formulaire qui demande de remplir un autre formulaire
     *   Quand on analyse le formulaire
     *   Alors le formulaire complémentaire est reconnu avec son libellé
     */
    public function testSubformWidgetLabelSurvivesPlaceholderImageMarkup()
    {
        $html = '<div data-gvv-type="subform" data-gvv-name="inscription_bia" data-gvv-form-slug="inscription-bia">'
              . '<img src="/assets/images/forms-widgets/subform-placeholder.svg" alt="Sous-formulaire à compléter"><br>'
              . 'Brevet d\'Initiation Aéronautique (BIA)</div>';

        $fields = $this->parser->parse_fields($html);

        $this->assertCount(1, $fields);
        $this->assertSame('inscription_bia', $fields[0]['name']);
        $this->assertSame('subform', $fields[0]['field_type']);
        $this->assertSame('Brevet d\'Initiation Aéronautique (BIA)', $fields[0]['label']);
    }

    /**
     * Scénario: Les contrôles de saisie et les champs d'identification sont reconnus
     *   Étant donné un formulaire dont le champ téléphone doit être numérique et sert à identifier la réponse
     *   Quand on analyse le formulaire
     *   Alors le contrôle de saisie demandé est retenu
     *   Et le champ est retenu pour identifier la réponse
     */
    public function testParsesValidationRulesAndIdentifierAttributes()
    {
        $html = '<input type="text" name="tel" data-gvv-validation="required|numeric" data-gvv-identifier="true">';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('required|numeric', $fields[0]['validation_rules']);
        $this->assertSame(1, $fields[0]['is_identifier']);
    }

    /**
     * Scénario: Un champ déclaré non identifiant ne sert pas à identifier la réponse
     *   Étant donné un formulaire dont un champ est explicitement déclaré comme non identifiant
     *   Quand on analyse le formulaire
     *   Alors ce champ n'est pas retenu pour identifier la réponse
     */
    public function testIdentifierFalseIsNotTreatedAsIdentifier()
    {
        $html = '<input type="text" name="tel" data-gvv-identifier="false">';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame(0, $fields[0]['is_identifier']);
    }

    /**
     * Scénario: Le libellé choisi par l'auteur du formulaire l'emporte
     *   Étant donné un champ qui a un libellé affiché et un libellé choisi pour les listes de réponses
     *   Quand on analyse le formulaire
     *   Alors le libellé choisi pour les listes est retenu
     */
    public function testDataGvvLabelWinsOverLabelForAndName()
    {
        $html = '<label for="c">Ignoré</label>'
              . '<input type="text" id="c" name="candidat_nom" data-gvv-label="Nom et prénom">';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('Nom et prénom', $fields[0]['label']);
    }

    /**
     * Scénario: Le libellé qui entoure un champ est utilisé
     *   Étant donné un champ placé à l'intérieur de son libellé
     *   Quand on analyse le formulaire
     *   Alors ce libellé est retenu
     */
    public function testWrappingLabelWithoutForIsUsed()
    {
        $html = '<div class="field-row"><label>Nom et prénom<input type="text" name="candidat_nom"></label></div>';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('Nom et prénom', $fields[0]['label']);
    }

    /**
     * Scénario: Le libellé placé juste avant un champ est utilisé
     *   Étant donné un champ obligatoire précédé de son libellé et d'une étoile
     *   Quand on analyse le formulaire
     *   Alors ce libellé est retenu sans l'étoile
     */
    public function testPrecedingSiblingLabelWithoutForIsUsed()
    {
        $html = '<div class="field"><label>Prénom <span class="text-danger">*</span></label>'
              . '<input type="text" name="prenom" required data-gvv-identifier="true"></div>';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('Prénom', $fields[0]['label']);
    }

    /**
     * Scénario: Un simple texte placé avant un champ n'est pas son libellé
     *   Étant donné un champ précédé d'un texte ordinaire
     *   Quand on analyse le formulaire
     *   Alors le nom du champ sert de libellé
     */
    public function testPrecedingSiblingSpanIsNotUsedAsLabel()
    {
        $html = '<div class="field-line"><span class="fl-label">Nom :</span>'
              . '<input type="text" id="nom" name="nom" data-gvv-identifier="true"></div>';

        $fields = $this->parser->parse_fields($html);

        // A <span> is never a label source — falls back to the field name.
        $this->assertSame('nom', $fields[0]['label']);
    }

    /**
     * Scénario: Le libellé rattaché à un champ l'emporte sur le texte voisin
     *   Étant donné un champ précédé d'un libellé quelconque et rattaché à un autre libellé
     *   Quand on analyse le formulaire
     *   Alors le libellé rattaché au champ est retenu
     */
    public function testLabelForWinsOverPrecedingSiblingLabelWithoutFor()
    {
        $html = '<div><label>Mauvais</label><input type="text" id="x" name="x"></div>'
              . '<label for="x">Bon libellé</label>';

        $fields = $this->parser->parse_fields($html);

        $this->assertSame('Bon libellé', $fields[0]['label']);
    }

    /**
     * Scénario: Un formulaire vide n'a aucun champ
     *   Étant donné un formulaire sans contenu
     *   Quand on analyse le formulaire
     *   Alors aucun champ n'est trouvé
     */
    public function testEmptyHtmlReturnsEmptyArray()
    {
        $this->assertSame(array(), $this->parser->parse_fields(''));
        $this->assertSame(array(), $this->parser->parse_fields('   '));
    }

    /**
     * Scénario: Chaque champ garde le numéro de sa page
     *   Étant donné un formulaire de deux pages contenant chacune un champ
     *   Quand on analyse le formulaire
     *   Alors chaque champ est retenu avec le numéro de sa page
     */
    public function testParseFormPagesTagsEachFieldWithItsPageNumber()
    {
        $pages = array(
            array('page_number' => 1, 'content_html' => '<input type="text" name="nom">'),
            array('page_number' => 2, 'content_html' => '<input type="text" name="prenom">'),
        );

        $fields = $this->parser->parse_form_pages($pages);

        $this->assertCount(2, $fields);
        $this->assertSame(1, $fields[0]['page_number']);
        $this->assertSame('nom', $fields[0]['name']);
        $this->assertSame(2, $fields[1]['page_number']);
        $this->assertSame('prenom', $fields[1]['name']);
    }

    /**
     * Scénario: Les champs d'un formulaire se retrouvent par leur nom
     *   Étant donné un formulaire qui contient les champs nom et prénom
     *   Quand on cherche un champ par son nom
     *   Alors il est trouvé avec son libellé
     */
    public function testFieldsByNameIndexesByName()
    {
        $fields = array(
            array('name' => 'nom', 'label' => 'Nom'),
            array('name' => 'prenom', 'label' => 'Prénom'),
        );

        $by_name = $this->parser->fields_by_name($fields);

        $this->assertSame(array('nom', 'prenom'), array_keys($by_name));
        $this->assertSame('Prénom', $by_name['prenom']['label']);
    }
}
