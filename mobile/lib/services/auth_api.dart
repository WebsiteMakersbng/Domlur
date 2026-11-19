import 'package:firebase_auth/firebase_auth.dart' as fb;
import 'package:google_sign_in/google_sign_in.dart';
import 'package:sendotp_flutter_sdk/sendotp_flutter_sdk.dart';

import '../core/api_client.dart';
import '../models/user.dart';

/// Result of [AuthApi.verifyPhoneOtp] — either a completed login, or a new
/// number that still needs a name via [AuthApi.completePhoneSignup].
class PhoneOtpVerifyResult {
  PhoneOtpVerifyResult.loggedIn(this.user) : verifiedToken = null;
  PhoneOtpVerifyResult.needsName(this.verifiedToken) : user = null;

  final AppUser? user;
  final String? verifiedToken;
  bool get needsName => verifiedToken != null;
}

/// Both paths end the same way: a Firebase ID token or a set of email/password
/// credentials goes to the API, which verifies it and returns
/// `{user, token}` — the token is a Sanctum bearer token, same as the web app
/// gets from AuthController::firebase() / PasswordAuthController.
class AuthApi {
  const AuthApi._();
  static const instance = AuthApi._();

  ApiClient get _c => ApiClient.instance;

  Future<AppUser> signInWithGoogle() async {
    final googleUser = await GoogleSignIn().signIn();
    if (googleUser == null) {
      throw ApiException('cancelled', 'Sign-in was cancelled.');
    }
    final googleAuth = await googleUser.authentication;
    final credential = fb.GoogleAuthProvider.credential(
      accessToken: googleAuth.accessToken,
      idToken: googleAuth.idToken,
    );
    final fbCredential = await fb.FirebaseAuth.instance.signInWithCredential(credential);
    final idToken = await fbCredential.user?.getIdToken();
    if (idToken == null) {
      throw ApiException('invalid_token', 'Could not get a sign-in token from Google.');
    }
    return completeFirebaseLogin(idToken, name: googleUser.displayName);
  }

  /// India-specific phone OTP via MSG91's widget SDK. Firebase's own phone
  /// auth is unreliable for +91 numbers regardless of Firebase console
  /// settings — TRAI/DLT rules mean Indian carriers block non-DLT-registered
  /// SMS at the network level, confirmed this session on both web and
  /// Android. MSG91's widget is DLT-compliant, so it replaces Firebase for
  /// this one path; Google sign-in is unaffected and still goes via Firebase.
  /// `phoneWithCountryCode` must have the country code with no "+" (MSG91's
  /// own convention), e.g. "918148983135".
  Future<String> sendPhoneOtp(String phoneWithCountryCode) async {
    final response = await OTPWidget.sendOTP({'identifier': phoneWithCountryCode});
    // TEMPORARY debug visibility into MSG91's real response shape — remove
    // once the field names below are confirmed against a live send.
    // ignore: avoid_print
    print('MSG91 sendOTP raw response: $response');
    final reqId = response?['message']?.toString();
    if (response?['type'] != 'success' || reqId == null || reqId.isEmpty) {
      throw ApiException('otp_send_failed', 'Could not send the code. Check the number and try again.');
    }
    return reqId;
  }

  /// Verifies the code with MSG91, then hands the resulting access-token to
  /// our backend, which re-verifies it server-side before trusting it — the
  /// same reason Firebase ID tokens are checked server-side rather than
  /// taken at face value.
  Future<PhoneOtpVerifyResult> verifyPhoneOtp({required String reqId, required String otp}) async {
    final response = await OTPWidget.verifyOTP({'reqId': reqId, 'otp': otp});
    final accessToken = response?['message']?.toString();
    if (response?['type'] != 'success' || accessToken == null || accessToken.isEmpty) {
      throw ApiException('invalid_otp', 'That code is incorrect or expired.');
    }

    final r = await _c.post('/auth/msg91/verify', body: {'access_token': accessToken});
    if (r.map['needs_name'] == true) {
      return PhoneOtpVerifyResult.needsName(r.map['verified_token'] as String);
    }
    await _c.setToken(r.map['token'] as String);
    return PhoneOtpVerifyResult.loggedIn(AppUser.fromJson((r.map['user'] as Map).cast<String, dynamic>()));
  }

  /// Completes signup for a brand-new number — the phone was already proven
  /// server-side in [verifyPhoneOtp]; this just attaches the name.
  Future<AppUser> completePhoneSignup({required String verifiedToken, required String name}) async {
    final r = await _c.post('/auth/msg91/complete-signup', body: {
      'verified_token': verifiedToken,
      'name': name,
    });
    await _c.setToken(r.map['token'] as String);
    return AppUser.fromJson((r.map['user'] as Map).cast<String, dynamic>());
  }

  /// Exchanges a verified Firebase ID token (from Google or phone sign-in)
  /// for a Sanctum bearer token. `name` is only used the first time we see
  /// this identity, to create the account.
  Future<AppUser> completeFirebaseLogin(String idToken, {String? name}) async {
    final r = await _c.post('/auth/firebase', body: {
      'id_token': idToken,
      'name': ?name,
    });
    await _c.setToken(r.map['token'] as String);
    return AppUser.fromJson((r.map['user'] as Map).cast<String, dynamic>());
  }

  Future<AppUser> register({required String name, required String email, required String password}) async {
    final r = await _c.post('/auth/register', body: {
      'name': name,
      'email': email,
      'password': password,
      'password_confirmation': password,
    });
    await _c.setToken(r.map['token'] as String);
    return AppUser.fromJson((r.map['user'] as Map).cast<String, dynamic>());
  }

  Future<AppUser> login({required String email, required String password}) async {
    final r = await _c.post('/auth/login', body: {'email': email, 'password': password});
    await _c.setToken(r.map['token'] as String);
    return AppUser.fromJson((r.map['user'] as Map).cast<String, dynamic>());
  }

  Future<void> forgotPassword(String email) => _c.post('/auth/forgot-password', body: {'email': email});

  Future<void> resetPassword({
    required String email,
    required String token,
    required String password,
  }) =>
      _c.post('/auth/reset-password', body: {
        'email': email,
        'token': token,
        'password': password,
        'password_confirmation': password,
      });

  Future<void> logout() async {
    try {
      await _c.post('/auth/logout');
    } on ApiException {
      // Signing out locally matters more than the server acknowledging it.
    }
    try {
      await fb.FirebaseAuth.instance.signOut();
      // disconnect(), not signOut() — signOut() only clears this app's local
      // session, but leaves the account cached as "last used" on the device,
      // so the next sign-in silently reuses it instead of showing the
      // picker. disconnect() fully revokes the grant, forcing a real choice.
      await GoogleSignIn().disconnect();
    } catch (_) {
      // Not signed in via Google — fine.
    }
    await _c.setToken(null);
    await _c.clearCachedUser();
  }

  Future<AppUser> me() async => AppUser.fromJson((await _c.get('/me')).map);

  Future<AppUser> updateProfile({String? name, String? email, String? phone}) async =>
      AppUser.fromJson((await _c.put('/me', body: {
        'name': ?name,
        'email': ?email,
        'phone': ?phone,
      })).map);

  Future<void> updateNotificationPreferences(Map<String, bool> preferences) =>
      _c.put('/me/notification-preferences', body: {'preferences': preferences});

  /// Requesting the property_manager role — an admin reviews and approves it
  /// separately; this just files the request. Throws ApiException('already_pending', ...)
  /// if one is already awaiting review.
  Future<int> submitPmApplication({String? businessName, String? businessDetails}) async {
    final r = await _c.post('/pm-applications', body: {
      'business_name': businessName,
      'business_details': businessDetails,
    });
    return r.map['id'] as int;
  }
}
