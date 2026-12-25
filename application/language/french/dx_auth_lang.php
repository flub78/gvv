<?php

// Même message que le compte existe ou non

$lang['auth_login_failed'] = "Identifiant ou mot de passe incorrect. Si vous l'avez oublié ou si vous ne vous êtes pas connecté depuis longtemps, utilisez « Mot de passe oublié ».";

$lang['auth_username_or_email_not_exist'] = "Utilisateur ou courriel inconnu.";
$lang['auth_not_activated'] = "Votre compte n'a pas encore été activé. Relevez votre courrier électronique SVP.";
$lang['auth_no_user_role'] = "Vous n'avez pas le droit de vous connecter à cette section.";
$lang['auth_request_sent'] = "Vous avez déjà demandé à changer de mot de passe. Relevez votre courrier électronique SVP.";
$lang['auth_incorrect_old_password'] = "Mot de passe précédent incorrect.";
$lang['auth_password_not_saved'] = "Le mot de passe n'a pas pu être enregistré. Réessayez, puis prévenez un administrateur si l'erreur persiste.";
$lang['auth_incorrect_password'] = "Mot de passe incorrect.";

// Email subject
$lang['auth_account_subject'] = "%s détails du compte";
$lang['auth_activate_subject'] = "%s activation";
$lang['auth_forgot_password_subject'] = "Demande de nouveau mot de passe";

// Email content
$lang['auth_account_content'] = "Bienvenue à %s,

Merci de vous être enregistré. Votre compte a été créé.

Vous pouvez vous connecter avec votre identifiant ou votre adresse email:

Identifiant: %s
Email: %s

Vous pouvez vous connecter à l'adresse %s

Nous espérons que vous apprécierez le service.

Cordialement,
L'équipe %s";

$lang['auth_activate_content'] = "Bienvenue %s,

Pour activer votre compte, cliquez sur le lien d'activation ci-dessous:
%s

Faites le avant %s heures, sinon votre enregistrement deviendra obsolète et vous aurez à vous enregistrer à nouveau.

Vous pouvez vous connecter avec votre identifiant ou votre adresse email:

Identifiant: %s
Email: %s

Nous espérons que vous apprécierez le service.

Cordialement,
L'équipe %s
";

$lang['auth_forgot_password_content'] = "Vous avez demandé la réinitialisation de votre mot de passe.

Cliquez sur le lien ci-dessous pour choisir un nouveau mot de passe :
%s

Ce lien est valable %d minutes. Passé ce délai, vous devrez refaire une demande.

En cas de problème, contactez %s.

Cordialement,
L'équipe GVV
";

/* End of file dx_auth_lang.php */
/* Location: ./application/language/english/dx_auth_lang.php */