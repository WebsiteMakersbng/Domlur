import 'dart:convert';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api_client.dart';
import '../core/config.dart';
import '../models/conversation.dart';
import '../models/lease.dart';
import '../models/listing.dart';
import '../models/user.dart';
import '../services/announcements_api.dart';
import '../services/applications_api.dart';
import '../services/auth_api.dart';
import '../services/documents_api.dart';
import '../services/kyc_api.dart';
import '../services/leads_api.dart';
import '../services/leases_api.dart';
import '../services/listings_api.dart';
import '../services/maintenance_api.dart';
import '../services/messages_api.dart';
import '../services/notifications_api.dart';
import '../services/reports_api.dart';
import '../services/reviews_api.dart';
import '../services/technicians_api.dart';
import '../services/visits_api.dart';

final authApiProvider = Provider((_) => AuthApi.instance);
final listingsApiProvider = Provider((_) => ListingsApi.instance);
final applicationsApiProvider = Provider((_) => ApplicationsApi.instance);
final leasesApiProvider = Provider((_) => LeasesApi.instance);
final pmLeasesApiProvider = Provider((_) => PmLeasesApi.instance);
final kycApiProvider = Provider((_) => PmKycApi.instance);
final maintenanceApiProvider = Provider((_) => MaintenanceApi.instance);
final leadsApiProvider = Provider((_) => LeadsApi.instance);
final pmReviewsApiProvider = Provider((_) => PmReviewsApi.instance);
final techniciansApiProvider = Provider((_) => TechniciansApi.instance);
final announcementsApiProvider = Provider((_) => AnnouncementsApi.instance);
final visitsApiProvider = Provider((_) => VisitsApi.instance);
final messagesApiProvider = Provider((_) => MessagesApi.instance);
final documentsApiProvider = Provider((_) => DocumentsApi.instance);
final reviewsApiProvider = Provider((_) => ReviewsApi.instance);
final notificationsApiProvider = Provider((_) => NotificationsApi.instance);
final pmReportsApiProvider = Provider((_) => PmReportsApi.instance);

// ---- session ---------------------------------------------------------------

/// Signed-in user, or null when browsing anonymously.
/// Browsing anonymously is fully supported — the API gates nothing on
/// /listings itself, only actions like applying, saving, or messaging.
class SessionNotifier extends StateNotifier<AsyncValue<AppUser?>> {
  SessionNotifier(this._auth) : super(const AsyncValue.loading()) {
    restore();
  }

  final AuthApi _auth;

  /// True only while `state` holds a stale on-disk profile rather than a
  /// genuine /me response — distinct from `state.value != null` because the
  /// cache fallback below also leaves `state` non-null. _retryRestoreShortly
  /// checks this flag, not `state`, so it actually fires instead of
  /// mistaking its own fallback for a completed fetch.
  bool _usingStaleCache = false;

  /// Every path that lands a freshly-fetched user goes through here so the
  /// on-disk cache always mirrors `state` — restore() leans on that cache
  /// when a cold-start /me call can't complete at all (see below).
  Future<void> _setSignedIn(AppUser user) async {
    state = AsyncValue.data(user);
    _usingStaleCache = false;
    await ApiClient.instance.cacheUserJson(jsonEncode(user.toJson()));
  }

  Future<void> restore() async {
    await ApiClient.instance.loadToken();
    if (!ApiClient.instance.isSignedIn) {
      state = const AsyncValue.data(null);
      return;
    }
    try {
      await _setSignedIn(await _auth.me());
    } catch (e) {
      // Deliberately catches everything, not just ApiException: a decode error
      // (TypeError) here used to escape this handler entirely and leave `state`
      // pinned at AsyncValue.loading() forever, which every screen renders as
      // signed-out with no way to recover short of reinstalling. Whatever goes
      // wrong, this method must always leave `state` resolved.
      if (e is ApiException && e.status == 401) {
        // Genuinely revoked/expired token — this is the one case that should
        // actually sign the account out.
        await ApiClient.instance.setToken(null);
        await ApiClient.instance.clearCachedUser();
        state = const AsyncValue.data(null);
        _usingStaleCache = false;
      } else {
        // A network hiccup or transient server error here must NOT sign the
        // user out — that was the bug: even though the token on disk was
        // correctly left alone, `state` still flipped to null, so the app
        // LOOKED signed-out for this entire launch (every screen reads
        // `state`, not the token) whenever the very first /me call after a
        // cold start happened to fail — a slow network on launch, not an
        // expired session. Restore last-known profile from the on-disk
        // cache instead so the UI stays signed-in; the next successful /me
        // (this session's automatic retry below, or any authenticated
        // action) quietly refreshes it with live data.
        final cachedJson = await ApiClient.instance.loadCachedUserJson();
        if (cachedJson != null) {
          state = AsyncValue.data(AppUser.fromJson(jsonDecode(cachedJson) as Map<String, dynamic>));
          if (!_usingStaleCache) {
            _usingStaleCache = true;
            _retryRestoreShortly();
          }
        } else {
          // No cached profile to fall back on (e.g. this is the very first
          // /me call this account has ever made) — nothing to show but
          // guest for this launch, same as before.
          state = const AsyncValue.data(null);
        }
      }
    }
  }

  /// One quiet retry a couple of seconds later, for the common case where
  /// the very first request after process start races the OS/radio still
  /// bringing the network stack up. Doesn't loop or back off — restore() is
  /// also re-run by any authenticated action's own error handling, so this
  /// is just to smooth over that one specific race, not a general retry loop.
  void _retryRestoreShortly() {
    Future.delayed(const Duration(seconds: 3), () {
      if (!_usingStaleCache) return; // a real fetch already landed meanwhile
      restore();
    });
  }

  Future<AppUser> signInWithGoogle() async {
    final user = await _auth.signInWithGoogle();
    await _setSignedIn(user);
    return user;
  }

  Future<String> sendPhoneOtp(String phoneWithCountryCode) => _auth.sendPhoneOtp(phoneWithCountryCode);

  Future<PhoneOtpVerifyResult> verifyPhoneOtp({required String reqId, required String otp}) async {
    final result = await _auth.verifyPhoneOtp(reqId: reqId, otp: otp);
    if (!result.needsName) await _setSignedIn(result.user!);
    return result;
  }

  Future<AppUser> completePhoneSignup({required String verifiedToken, required String name}) async {
    final user = await _auth.completePhoneSignup(verifiedToken: verifiedToken, name: name);
    await _setSignedIn(user);
    return user;
  }

  Future<AppUser> completeFirebaseLogin(String idToken, {String? name}) async {
    final user = await _auth.completeFirebaseLogin(idToken, name: name);
    await _setSignedIn(user);
    return user;
  }

  Future<AppUser> register({required String name, required String email, required String password}) async {
    final user = await _auth.register(name: name, email: email, password: password);
    await _setSignedIn(user);
    return user;
  }

  Future<AppUser> login({required String email, required String password}) async {
    final user = await _auth.login(email: email, password: password);
    await _setSignedIn(user);
    return user;
  }

  Future<void> signOut() async {
    await _auth.logout();
    state = const AsyncValue.data(null);
    // Invalidates any pending _retryRestoreShortly timer from a stale-cache
    // fallback earlier this session, so it can't fire after a sign-out (or a
    // sign-in as a different account) and overwrite the state it finds then.
    _usingStaleCache = false;
  }

  Future<void> refresh() async {
    if (!ApiClient.instance.isSignedIn) return;
    try {
      await _setSignedIn(await _auth.me());
    } on ApiException {
      // keep the previous value
    }
  }
}

final sessionProvider =
    StateNotifierProvider<SessionNotifier, AsyncValue<AppUser?>>(
        (ref) => SessionNotifier(ref.read(authApiProvider)));

final currentUserProvider = Provider<AppUser?>((ref) => ref.watch(sessionProvider).value);
final isSignedInProvider = Provider<bool>((ref) => ref.watch(currentUserProvider) != null);
final isTenantProvider = Provider<bool>((ref) => ref.watch(currentUserProvider)?.isTenant ?? false);
final isPropertyManagerProvider =
    Provider<bool>((ref) => ref.watch(currentUserProvider)?.isPropertyManager ?? false);
final isAdminProvider = Provider<bool>((ref) => ref.watch(currentUserProvider)?.isAdmin ?? false);
/// Listing creation is PM-or-admin per ListingController::store() — the same
/// pair gates the FAB, the profile tile, and the /post route redirect.
final canPostListingProvider =
    Provider<bool>((ref) => ref.watch(isPropertyManagerProvider) || ref.watch(isAdminProvider));
final phoneRequiredProvider =
    Provider<bool>((ref) => ref.watch(currentUserProvider)?.phoneRequired ?? false);

/// The signed-in user's id, or null for a guest. Every provider below that
/// holds another account's private data (messages, applications, visits,
/// notifications, leases, KYC/tenant profile, my-listings, favorites) or
/// even just a viewer-specific flag (is_favorite on the feed/listing detail)
/// watches this as its first line.
///
/// Why: Riverpod's global providers cache their last value forever until
/// something invalidates them — signing out only resets `sessionProvider`
/// itself, so nothing else refetches on its own. Confirmed live: a guest
/// (session correctly showing signed-out on Profile) could still see a
/// previous account's real conversation on the Messages tab, because that
/// provider was never invalidated on logout and Riverpod just kept serving
/// its last-fetched value. Watching this provider makes every dependent
/// provider rebuild the instant the identity changes — sign-out, sign-in, or
/// switching accounts on the same device — instead of relying on a
/// hand-maintained list of providers to invalidate, which is exactly the
/// kind of list that's easy to forget to extend for the next new provider.
final _sessionIdentityProvider = Provider<int?>((ref) => ref.watch(currentUserProvider)?.id);

// ---- feed ------------------------------------------------------------------

final filtersProvider = StateProvider<ListingFilters>((_) => const ListingFilters());

class FeedState {
  const FeedState({
    this.listings = const [],
    this.loading = false,
    this.loadingMore = false,
    this.page = 1,
    this.totalPages = 1,
    this.total = 0,
    this.showing = '',
    this.error,
  });

  final List<Listing> listings;
  final bool loading;
  final bool loadingMore;
  final int page;
  final int totalPages;
  final int total;
  final String showing;
  final String? error;

  bool get hasMore => page < totalPages;

  FeedState copyWith({
    List<Listing>? listings,
    bool? loading,
    bool? loadingMore,
    int? page,
    int? totalPages,
    int? total,
    String? showing,
    String? error,
    bool clearError = false,
  }) =>
      FeedState(
        listings: listings ?? this.listings,
        loading: loading ?? this.loading,
        loadingMore: loadingMore ?? this.loadingMore,
        page: page ?? this.page,
        totalPages: totalPages ?? this.totalPages,
        total: total ?? this.total,
        showing: showing ?? this.showing,
        error: clearError ? null : (error ?? this.error),
      );
}

class FeedNotifier extends StateNotifier<FeedState> {
  FeedNotifier(this._api, this._filters) : super(const FeedState()) {
    load();
  }

  final ListingsApi _api;
  final ListingFilters _filters;

  Future<void> load() async {
    state = state.copyWith(loading: true, clearError: true);
    try {
      final page = await _api.list(_filters, page: 1, perPage: AppConfig.pageSize);
      state = FeedState(
        listings: page.listings,
        page: 1,
        totalPages: page.totalPages,
        total: page.total,
        showing: page.showing,
      );
    } on ApiException catch (e) {
      state = state.copyWith(loading: false, error: e.message);
    }
  }

  Future<void> loadMore() async {
    if (state.loadingMore || !state.hasMore) return;
    state = state.copyWith(loadingMore: true);
    try {
      final next = await _api.list(_filters, page: state.page + 1, perPage: AppConfig.pageSize);
      state = state.copyWith(
        listings: [...state.listings, ...next.listings],
        page: state.page + 1,
        loadingMore: false,
      );
    } on ApiException {
      state = state.copyWith(loadingMore: false);
    }
  }

  /// Reflect a favourite toggle locally so the feed does not have to refetch.
  void setFavorite(int listingId, bool value) {
    state = state.copyWith(
      listings: [
        for (final l in state.listings)
          l.id == listingId ? l.copyWith(isFavorite: value) : l,
      ],
    );
  }
}

/// Rebuilds whenever the filters change — the family key is the filter set.
final feedProvider = StateNotifierProvider<FeedNotifier, FeedState>((ref) {
  ref.watch(_sessionIdentityProvider); // is_favorite is viewer-specific — see its doc comment
  final filters = ref.watch(filtersProvider);
  return FeedNotifier(ref.read(listingsApiProvider), filters);
});

// ---- listing detail ----------------------------------------------------------
// Moved here (from being screen-local) for the same reason as
// conversationsProvider above — the embedded is_favorite flag is
// viewer-specific, so this needs the identity watch too.

final listingDetailProvider = FutureProvider.family<ListingDetailResult, int>((ref, id) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(listingsApiProvider).get(id);
});

// ---- reference data --------------------------------------------------------

final localitiesProvider = FutureProvider((ref) => ref.read(listingsApiProvider).localities());
final amenitiesProvider = FutureProvider((ref) => ref.read(listingsApiProvider).amenities());
final citiesProvider = FutureProvider((ref) => ref.read(listingsApiProvider).cities());

// ---- favorites -------------------------------------------------------------

final favoritesProvider = FutureProvider<List<Listing>>((ref) async {
  ref.watch(_sessionIdentityProvider);
  if (!ref.watch(isSignedInProvider)) return [];
  return ref.read(listingsApiProvider).favorites();
});

// ---- my listings (PM's own posted listings) --------------------------------

final myListingsProvider = FutureProvider<List<Listing>>((ref) async {
  ref.watch(_sessionIdentityProvider);
  if (!ref.watch(isSignedInProvider)) return [];
  return ref.read(listingsApiProvider).mine();
});

// ---- tenant/user shared list screens ----------------------------------------

final myApplicationsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(applicationsApiProvider).list();
});
final myInterestedProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(leadsApiProvider).mine();
});
final myVisitsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(visitsApiProvider).list();
});
final myNotificationsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(notificationsApiProvider).list();
});

// ---- tenant dashboard --------------------------------------------------------

final tenantProfileProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(leasesApiProvider).tenantProfile();
});
final myLeasesProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(leasesApiProvider).mine();
});
final myMaintenanceTicketsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(maintenanceApiProvider).list();
});
final myAnnouncementsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(announcementsApiProvider).list();
});

// ---- PM dashboard -------------------------------------------------------------
// Every one of these is owner-scoped server-side, so they all watch the
// session identity for the same reason the tenant-side providers above do.

final pmShowArchivedProvider = StateProvider<bool>((_) => false);

/// Separate from myListingsProvider (always active-only, used by the
/// "My listings" profile tile) because the PM tab additionally needs the
/// archived toggle without disturbing that simpler screen's caching.
final pmListingsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  final archived = ref.watch(pmShowArchivedProvider);
  return ref.read(listingsApiProvider).mine(archived: archived);
});

final listingPhotosProvider = FutureProvider.family<List<ListingPhoto>, int>((ref, listingId) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(listingsApiProvider).photos(listingId);
});

final pmLeasesProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmLeasesApiProvider).list();
});

final pmLeadsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(leadsApiProvider).list();
});

final pmTechniciansProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(techniciansApiProvider).list();
});

final pmTechnicianTypesProvider = FutureProvider((ref) => ref.read(techniciansApiProvider).types());

final pmPendingKycProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(kycApiProvider).pending();
});

final pmPendingReviewsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmReviewsApiProvider).pending();
});

final pmOccupancyReportProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmReportsApiProvider).occupancy();
});

final pmMaintenanceReportProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmReportsApiProvider).maintenance();
});

final pmPerformanceReportProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmReportsApiProvider).propertyPerformance();
});

/// Rent ledger for one lease — family-keyed by lease id.
final pmLeasePaymentsProvider = FutureProvider.family<List<RentPayment>, int>((ref, leaseId) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(pmLeasesApiProvider).payments(leaseId);
});

// ---- messaging ---------------------------------------------------------------
// Moved here (from being screen-local) so they're covered by the same
// identity-watch mechanism — this pair is exactly what leaked a signed-out
// guest another account's real conversation before this fix.

final conversationsProvider = FutureProvider((ref) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(messagesApiProvider).list();
});

final conversationThreadProvider = FutureProvider.family<ConversationDetail, int>((ref, id) {
  ref.watch(_sessionIdentityProvider);
  return ref.read(messagesApiProvider).get(id);
});
