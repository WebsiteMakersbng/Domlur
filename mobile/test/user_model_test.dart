import 'package:flatx/models/user.dart';
import 'package:flutter_test/flutter_test.dart';

/// Regression cover for the "signed out every time I reopen the app" bug.
///
/// GET /me returned `notification_preferences: []` (PHP can't distinguish an
/// empty list from an empty map, and json_encode picks `[]`) for any account
/// that had never toggled a preference. AppUser.fromJson cast that field
/// straight to a Map, so decoding threw a TypeError — not an ApiException —
/// which escaped SessionNotifier.restore()'s handler and left the session
/// pinned at loading() forever. Every screen renders that as signed-out, and
/// no retry could ever clear it. Login itself was unaffected, because the
/// login response never carries this field, which is why it looked like the
/// session was being "lost" on restart rather than failing outright.
void main() {
  Map<String, dynamic> baseJson() => {
        'id': 105,
        'name': 'Santhosh Akash',
        'roles': ['property_manager', 'user'],
        'is_verified': false,
        'email': 'test@example.com',
        'phone': '8608272774',
        'phone_required': false,
      };

  group('AppUser.fromJson notification_preferences', () {
    test('decodes an empty JSON list without throwing', () {
      final user = AppUser.fromJson(baseJson()..['notification_preferences'] = []);

      expect(user.notificationPreferences, isEmpty);
      expect(user.id, 105);
    });

    test('decodes a populated map', () {
      final user = AppUser.fromJson(
        baseJson()..['notification_preferences'] = {'lease': false, 'visit': true},
      );

      expect(user.notificationPreferences, {'lease': false, 'visit': true});
    });

    test('decodes an empty map', () {
      final user = AppUser.fromJson(baseJson()..['notification_preferences'] = <String, dynamic>{});

      expect(user.notificationPreferences, isEmpty);
    });

    test('decodes a missing field', () {
      final user = AppUser.fromJson(baseJson());

      expect(user.notificationPreferences, isEmpty);
    });
  });

  test('round-trips through toJson for the on-disk session cache', () {
    final user = AppUser.fromJson(
      baseJson()..['notification_preferences'] = {'lease': false},
    );

    final restored = AppUser.fromJson(user.toJson());

    expect(restored.id, user.id);
    expect(restored.name, user.name);
    expect(restored.roles, user.roles);
    expect(restored.notificationPreferences, user.notificationPreferences);
  });
}
