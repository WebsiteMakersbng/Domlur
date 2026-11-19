int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Matches AuthController::userPayload() + MeController's extension —
/// `roles` is plural since a user can hold multiple (e.g. tenant + technician).
class AppUser {
  AppUser({
    required this.id,
    required this.name,
    required this.roles,
    required this.isVerified,
    this.email,
    this.phone,
    this.phoneRequired = false,
    this.notificationPreferences = const {},
  });

  final int id;
  final String name;
  final List<String> roles;
  final bool isVerified;
  final String? email;
  final String? phone;
  /// True when this account signed in with Google (which never gives us a
  /// phone number) and hasn't added one yet — matches AuthController's
  /// `phone_required` field.
  final bool phoneRequired;
  final Map<String, bool> notificationPreferences;

  bool hasRole(String slug) => roles.contains(slug);
  bool get isTenant => hasRole('tenant');
  bool get isPropertyManager => hasRole('property_manager');
  bool get isAdmin => hasRole('super_admin') || hasRole('moderator');
  bool get isTechnician => hasRole('technician');

  String get initial => name.isEmpty ? '?' : name[0].toUpperCase();

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: _toIntOr(j['id'], 0),
        name: j['name'] as String? ?? '',
        roles: (j['roles'] as List? ?? const []).cast<String>(),
        isVerified: j['is_verified'] as bool? ?? false,
        email: j['email'] as String?,
        phone: j['phone'] as String?,
        phoneRequired: j['phone_required'] as bool? ?? false,
        notificationPreferences: switch (j['notification_preferences']) {
          final Map m => m.cast<String, bool>(),
          _ => const <String, bool>{},
        },
      );

  /// For SessionNotifier's local cache only (see ApiClient.cacheUserJson) —
  /// not sent anywhere, so it doesn't need to match the API's own shape byte
  /// for byte, just round-trip cleanly through fromJson.
  Map<String, dynamic> toJson() => {
        'id': id,
        'name': name,
        'roles': roles,
        'is_verified': isVerified,
        'email': email,
        'phone': phone,
        'phone_required': phoneRequired,
        'notification_preferences': notificationPreferences,
      };
}
