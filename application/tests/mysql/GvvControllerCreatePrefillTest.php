<?php

/**
 * @feature Socle technique
 */

use PHPUnit\Framework\TestCase;

/**
 * HTTP tests for Gvv_Controller::create() GET prefill (Lot 12 — export d'une
 * réponse de formulaire vers un formulaire de création GVV).
 *
 * Like FormsAdminSubmissionRotateTest, this can only be exercised over real
 * HTTP (session/role-gated controller, no curl in this environment — PHP's
 * http:// stream wrapper with a manually captured session cookie).
 */
class GvvControllerCreatePrefillTest extends TestCase
{

    private function http_get($url, $cookie = null)
    {
        return GvvTestHttp::get($url, $cookie)['body'];
    }

    /**
     * Scénario: Un formulaire de création peut être prérempli par un lien
     *   Étant donné un lien vers la création d'un membre qui indique son nom
     *   Quand un administrateur suit ce lien
     *   Alors le nom est déjà rempli
     */
    public function testCreateIsPrefilledFromKnownColumnQueryParam()
    {
        $cookie = GvvTestHttp::login();
        $this->assertNotNull($cookie, 'La connexion admin doit renvoyer un cookie de session.');

        $value = 'SmokeExport' . rand(1000, 9999);
        $body = $this->http_get(GvvTestHttp::base_url() . 'membre/create?mnom=' . urlencode($value), $cookie);

        $this->assertStringContainsString(
            'name="mnom" value="' . $value . '"',
            $body,
            'Un parametre GET correspondant a une colonne connue (mnom) doit prereplir le champ.'
        );
    }

    /**
     * Scénario: Un formulaire de création est vide par défaut
     *   Étant donné un lien ordinaire vers la création d'un membre
     *   Quand un administrateur suit ce lien
     *   Alors le nom est vide
     */
    public function testCreateWithoutQueryParamsIsUnchanged()
    {
        $cookie = GvvTestHttp::login();
        $body = $this->http_get(GvvTestHttp::base_url() . 'membre/create', $cookie);

        $this->assertStringContainsString('name="mnom" value=""', $body);
    }

    /**
     * Scénario: Une information inconnue dans un lien est ignorée
     *   Étant donné un lien vers la création d'un membre qui contient une information inconnue
     *   Quand un administrateur suit ce lien
     *   Alors cette information n'apparaît pas dans la page
     */
    public function testCreateIgnoresUnknownQueryParam()
    {
        $cookie = GvvTestHttp::login();
        $body = $this->http_get(GvvTestHttp::base_url() . 'membre/create?not_a_column=hacked', $cookie);

        $this->assertStringNotContainsString('hacked', $body);
    }
}
