<?php
/**
 * InfoDevis Admin — page de connexion de l'équipe (LOT2, 03/11/2026).
 *
 * Affichée sur /infodevis-admin/ (ou l'hôte admin) quand l'utilisateur n'est pas
 * connecté. Elle n'invente aucun système de comptes : le formulaire poste vers
 * wp-login.php (authentification WordPress, limitation des tentatives, puis
 * double authentification Two-Factor si elle est activée pour le compte).
 *
 * États gérés : erreur d'identifiants, compte bloqué (trop de tentatives),
 * déconnexion effectuée, session expirée, accès refusé (compte sans droits).
 */

if (!defined('ABSPATH')) {
    exit;
}

/** Message selon le code reçu en ?erreur= / ?info=. */
function ida_login_message(): array
{
    $err  = sanitize_key((string) ($_GET['erreur'] ?? ''));
    $info = sanitize_key((string) ($_GET['info'] ?? ''));
    $map  = [
        'erreur:1'        => ['error', 'Identifiant ou mot de passe incorrect.'],
        'erreur:locked'   => ['error', 'Trop de tentatives. Patientez quelques minutes avant de réessayer.'],
        'erreur:droits'   => ['error', 'Ce compte n’a pas accès à l’administration InfoDevis.'],
        'erreur:expired'  => ['warning', 'Votre session a expiré. Merci de vous reconnecter.'],
        'info:deconnecte' => ['success', 'Vous êtes bien déconnecté.'],
        'info:mdp'        => ['success', 'Si ce compte existe, un email de réinitialisation vient d’être envoyé.'],
    ];
    if ($err !== '' && isset($map['erreur:' . $err])) {
        return $map['erreur:' . $err];
    }
    if ($info !== '' && isset($map['info:' . $info])) {
        return $map['info:' . $info];
    }
    return ['', ''];
}

/** Rendu de la page (HTML autonome, sans thème ni wp-admin). */
function ida_render_login_page(): void
{
    // Cookie de test exigé par wp-login.php (même mécanisme que la page /connexion/).
    if (!isset($_COOKIE[TEST_COOKIE]) && !headers_sent()) {
        setcookie(TEST_COOKIE, 'WP Cookie check', 0, COOKIEPATH, COOKIE_DOMAIN, is_ssl(), true);
    }
    nocache_headers();
    status_header(200);
    header('Content-Type: text/html; charset=utf-8');

    [$kind, $message] = ida_login_message();
    // Pas wp_login_url() : le filtre login_url du cœur renvoie /connexion/ (page membres).
    $action      = site_url('wp-login.php', 'login_post');
    $redirect_to = ida_app_url('/dashboard');
    $lost        = wp_lostpassword_url($redirect_to);
    $site_name   = get_bloginfo('name');
    $home        = home_url('/');
    $favicon     = get_template_directory_uri() . '/assets/images/favicon.svg';
    $css         = IDA_URL . 'assets/css/admin.css?v=' . IDA_VERSION;
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Connexion — Administration <?php echo esc_html($site_name); ?></title>
<link rel="icon" href="<?php echo esc_url($favicon); ?>" type="image/svg+xml">
<link rel="stylesheet" href="<?php echo esc_url($css); ?>">
</head>
<body class="ida-login-body">
<main class="ida-login" aria-labelledby="ida-login-title">
  <div class="ida-login__card">
    <div class="ida-login__brand">
      <span class="ida-sidebar__brand-mark">ID</span>
      <span>Info<span class="accent">Devis</span> · Administration</span>
    </div>
    <h1 id="ida-login-title">Connexion de l’équipe</h1>
    <p class="ida-login__sub">Accès réservé aux administrateurs et gestionnaires d’InfoDevis.</p>

    <?php if ($message !== '') : ?>
      <div class="ida-login__alert ida-login__alert--<?php echo esc_attr($kind); ?>" role="alert"><?php echo esc_html($message); ?></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url($action); ?>" class="ida-login__form" autocomplete="on">
      <label class="ida-field">
        <span class="ida-field__label">Identifiant ou email</span>
        <input class="ida-input" type="text" name="log" required autofocus autocapitalize="none" autocomplete="username" spellcheck="false">
      </label>
      <label class="ida-field">
        <span class="ida-field__label">Mot de passe</span>
        <input class="ida-input" type="password" name="pwd" required autocomplete="current-password">
      </label>
      <label class="ida-login__remember">
        <input type="checkbox" name="rememberme" value="forever"> <span>Rester connecté sur cet appareil</span>
      </label>
      <input type="hidden" name="redirect_to" value="<?php echo esc_attr($redirect_to); ?>">
      <input type="hidden" name="testcookie" value="1">
      <button type="submit" class="ida-btn ida-btn--primary ida-login__submit">Se connecter</button>
    </form>

    <div class="ida-login__links">
      <a href="<?php echo esc_url($lost); ?>">Mot de passe oublié ?</a>
      <a href="<?php echo esc_url($home); ?>">← Retour au site</a>
    </div>
    <p class="ida-login__foot">Connexion chiffrée en production (HTTPS) · double authentification requise pour l’équipe · tentatives limitées.</p>
  </div>
</main>
</body>
</html>
    <?php
}
