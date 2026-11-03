<?php
/**
 * InfoDevis Admin — double authentification obligatoire pour l'équipe (LOT2, 03/11/2026).
 *
 * S'appuie sur l'extension officielle « Two Factor » (wordpress.org, maintenue par
 * des contributeurs du cœur WordPress) : TOTP (application d'authentification),
 * codes de secours, email. Aucun second système de comptes.
 *
 * Règle : tout compte disposant de `idc_manage` (administrateurs, gestionnaires)
 * doit avoir au moins un fournisseur 2FA actif. Tant que ce n'est pas le cas,
 * l'application InfoDevis Admin affiche un écran d'activation (lien vers le profil
 * WordPress, seul endroit où Two Factor gère la configuration) et bloque le reste.
 */

if (!defined('ABSPATH')) {
    exit;
}

/** L'extension Two Factor est-elle disponible ? */
function ida_mfa_available(): bool
{
    return class_exists('Two_Factor_Core');
}

/** Le compte a-t-il la 2FA active ? */
function ida_mfa_enabled_for(int $user_id): bool
{
    return ida_mfa_available() && Two_Factor_Core::is_user_using_two_factor($user_id);
}

/** La 2FA est-elle exigée pour ce compte ? (équipe uniquement) */
function ida_mfa_required_for(int $user_id): bool
{
    return user_can($user_id, 'idc_manage') && apply_filters('ida_mfa_required', true, $user_id);
}

/** Le compte courant doit-il d'abord activer la 2FA ? */
function ida_mfa_setup_pending(): bool
{
    $uid = get_current_user_id();
    if (!$uid || !ida_mfa_available()) {
        return false;
    }
    return ida_mfa_required_for($uid) && !ida_mfa_enabled_for($uid);
}

/** Écran « activez la double authentification » (remplace l'application). */
function ida_render_mfa_setup_page(): void
{
    nocache_headers();
    header('Content-Type: text/html; charset=utf-8');
    $user    = wp_get_current_user();
    $profile = admin_url('profile.php#two-factor-options');
    $logout  = wp_logout_url(ida_app_url());
    $css     = IDA_URL . 'assets/css/admin.css?v=' . IDA_VERSION;
    ?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Double authentification requise — InfoDevis Admin</title>
<link rel="stylesheet" href="<?php echo esc_url($css); ?>">
</head>
<body class="ida-login-body">
<main class="ida-login">
  <div class="ida-login__card">
    <div class="ida-login__brand"><span class="ida-sidebar__brand-mark">ID</span><span>Info<span class="accent">Devis</span> · Administration</span></div>
    <h1>Activez la double authentification</h1>
    <p class="ida-login__sub">Bonjour <?php echo esc_html($user->display_name); ?>. Pour protéger les données des clients et des artisans, chaque membre de l’équipe doit confirmer sa connexion avec un second facteur (application d’authentification, codes de secours).</p>
    <ol class="ida-login__steps">
      <li>Ouvrez votre profil et, dans la section <strong>Two-Factor Options</strong>, cochez <strong>Time Based One-Time Password (TOTP)</strong>.</li>
      <li>Scannez le QR code avec une application (Google Authenticator, Microsoft Authenticator, Aegis, 1Password…) et saisissez le code pour valider.</li>
      <li>Activez aussi <strong>Backup Verification Codes</strong> et conservez les codes en lieu sûr.</li>
      <li>Enregistrez le profil, puis revenez ici.</li>
    </ol>
    <a class="ida-btn ida-btn--primary ida-login__submit" href="<?php echo esc_url($profile); ?>">Configurer dans mon profil</a>
    <div class="ida-login__links">
      <a href="<?php echo esc_url(ida_app_url()); ?>">J’ai terminé, réessayer</a>
      <a href="<?php echo esc_url($logout); ?>">Se déconnecter</a>
    </div>
  </div>
</main>
</body>
</html>
    <?php
}

/* ── L'API d'administration exige aussi la 2FA (pas seulement l'interface) ── */
add_filter('rest_pre_dispatch', static function ($result, WP_REST_Server $server, WP_REST_Request $request) {
    if (str_starts_with($request->get_route(), '/idc/v1/admin/') && is_user_logged_in() && ida_mfa_setup_pending()) {
        return new WP_Error('ida_mfa_required', 'Double authentification requise : activez-la depuis votre profil.', ['status' => 403]);
    }
    return $result;
}, 10, 3);

/* ── Fournisseurs autorisés : TOTP + codes de secours + email (secours) ───── */
add_filter('two_factor_providers', static function (array $providers): array {
    // Pas de « dummy » ni de fournisseurs expérimentaux en production.
    unset($providers['Two_Factor_Dummy']);
    return $providers;
});

/* ── Les actions 2FA de wp-login.php sont autorisées par access-control.php ── */

/* ── Journal : activation / validation ─────────────────────────────────── */
add_action('two_factor_user_authenticated', static function ($user): void {
    if (function_exists('idc_security_log') && $user instanceof WP_User) {
        idc_security_log('mfa_ok', $user->user_login);
    }
});
add_action('wp_login_failed', static function (string $username, $error = null): void {
    if (function_exists('idc_security_log') && $error instanceof WP_Error && str_contains((string) $error->get_error_code(), 'two_factor')) {
        idc_security_log('mfa_failed', $username, (string) $error->get_error_code());
    }
}, 10, 2);
