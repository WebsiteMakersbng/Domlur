/// Build-time configuration.
///
/// The API host is a --dart-define so the same code can point at a local dev
/// server or the real deployment without a code change:
///   flutter run --dart-define=API_BASE=http://10.139.1.145/api/v1
///
/// Default is the live production API (Hostinger). Real device testing
/// against it needs nothing extra — it's already HTTPS and publicly
/// reachable, unlike the old localhost/XAMPP setup this replaced.
class AppConfig {
  const AppConfig._();

  static const apiBase = String.fromEnvironment(
    'API_BASE',
    defaultValue: 'https://darkturquoise-anteater-393129.hostingersite.com/api/v1',
  );

  static const appName = 'Domlur.com';
  static const tagline = 'Your Local Business Growth Partner';

  // MSG91 OTP widget — client-embeddable by design (same trust model as
  // Firebase's web config), not a secret. Replaces Firebase's phone auth,
  // which TRAI/DLT carrier-level SMS blocking makes unreliable for +91
  // numbers regardless of Firebase console settings (confirmed this session
  // on both web and Android). The account's separate server-side authkey
  // stays in api/.env, never here.
  // Supply your own at build time:
  //   flutter run --dart-define=MSG91_WIDGET_ID=... --dart-define=MSG91_TOKEN_AUTH=...
  static const msg91WidgetId = String.fromEnvironment('MSG91_WIDGET_ID');
  static const msg91TokenAuth = String.fromEnvironment('MSG91_TOKEN_AUTH');

  // Same Hostinger deployment as apiBase, minus the /api/v1 suffix — used only
  // to build a shareable link back to the web listing page.
  static const webBase = 'https://darkturquoise-anteater-393129.hostingersite.com';

  static String listingShareUrl(int id) => '$webBase/listings/$id';

  static const logo = 'assets/branding/app_icon.png';
  static const wordmark = 'assets/branding/domlur.png';
  static const iconMark = 'assets/branding/app_icon.png';

  static const pageSize = 20;
}
