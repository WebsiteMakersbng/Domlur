import 'package:firebase_core/firebase_core.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:sendotp_flutter_sdk/sendotp_flutter_sdk.dart';

import 'core/config.dart';
import 'core/theme.dart';
import 'models/listing.dart';
import 'providers/providers.dart';
import 'screens/applications_screen.dart';
import 'screens/become_pm_screen.dart';
import 'screens/conversation_screen.dart';
import 'screens/favorites_screen.dart';
import 'screens/home_screen.dart';
import 'screens/interested_screen.dart';
import 'screens/listing_detail_screen.dart';
import 'screens/login_screen.dart';
import 'screens/messages_screen.dart';
import 'screens/notifications_screen.dart';
import 'screens/pm/pm_dashboard_screen.dart';
import 'screens/post_listing_screen.dart';
import 'screens/profile_screen.dart';
import 'screens/tenant_dashboard_screen.dart';
import 'screens/visits_screen.dart';
import 'widgets/phone_required_gate.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  // Needed before any firebase_auth/google_sign_in call — without this,
  // Google sign-in throws "no Firebase App has been created" at first use.
  await Firebase.initializeApp();
  OTPWidget.initializeWidget(AppConfig.msg91WidgetId, AppConfig.msg91TokenAuth);
  runApp(const ProviderScope(child: FlatXHubApp()));
}

// Base shell branches: Explore | Saved | Interested | Messages | Profile.
// A 6th branch (My Tenancy, index 4) exists in the router unconditionally —
// StatefulShellRoute's branch set is fixed at construction — but _Shell only
// shows it in the bottom bar when the signed-in user actually has the tenant
// role, remapping visible tab index -> real branch index around it.
final _router = GoRouter(
  initialLocation: '/',
  routes: [
    StatefulShellRoute.indexedStack(
      builder: (_, _, shell) => _Shell(shell: shell),
      branches: [
        StatefulShellBranch(routes: [
          GoRoute(path: '/', builder: (_, _) => const HomeScreen()),
        ]),
        StatefulShellBranch(routes: [
          GoRoute(path: '/favorites', builder: (_, _) => const FavoritesScreen()),
        ]),
        StatefulShellBranch(routes: [
          GoRoute(path: '/interested', builder: (_, _) => const InterestedScreen()),
        ]),
        StatefulShellBranch(routes: [
          GoRoute(path: '/messages', builder: (_, _) => const MessagesScreen()),
        ]),
        StatefulShellBranch(routes: [
          GoRoute(
            path: '/tenant',
            // The bottom bar only shows this tab for tenants, but the tab
            // still needs somewhere to point at construction time (branch
            // sets are fixed), so a direct/deep link isn't blocked by the UI
            // being hidden alone — same defense-in-depth as /post and
            // /my-listings.
            redirect: (context, state) =>
                ProviderScope.containerOf(context, listen: false).read(isTenantProvider) ? null : '/',
            builder: (_, _) => const TenantDashboardScreen(),
          ),
        ]),
        StatefulShellBranch(routes: [
          GoRoute(path: '/profile', builder: (_, _) => const ProfileScreen()),
        ]),
      ],
    ),

    // Pushed on top of the shell.
    GoRoute(
      path: '/listing/:id',
      builder: (_, state) =>
          ListingDetailScreen(id: int.tryParse(state.pathParameters['id'] ?? '') ?? 0),
    ),
    GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
    GoRoute(
      path: '/post',
      // Defense in depth — the FAB and profile tile that link here are
      // already role-gated, but this stops a direct/deep link too, matching
      // the backend's own PM-or-admin-only rule instead of trusting only the
      // UI entry points.
      redirect: (context, state) =>
          ProviderScope.containerOf(context, listen: false).read(canPostListingProvider)
              ? null
              : '/',
      // state.extra carries the Listing being edited, if any — see
      // PmListingsTab's Edit action. context.push('/post') with no extra
      // still opens a blank create form exactly as before.
      builder: (_, state) => PostListingScreen(editing: state.extra as Listing?),
    ),
    GoRoute(
      path: '/pm',
      // Same defense-in-depth as /post above — the profile tile that links
      // here is already hidden for non-PMs, this stops a direct/deep link.
      redirect: (context, state) =>
          ProviderScope.containerOf(context, listen: false).read(canPostListingProvider)
              ? null
              : '/',
      builder: (_, _) => const PmDashboardScreen(),
    ),
    GoRoute(path: '/become-pm', builder: (_, _) => const BecomePmScreen()),
    GoRoute(path: '/applications', builder: (_, _) => const ApplicationsScreen()),
    GoRoute(path: '/notifications', builder: (_, _) => const NotificationsScreen()),
    GoRoute(path: '/visits', builder: (_, _) => const VisitsScreen()),
    GoRoute(
      path: '/messages/:id',
      builder: (_, state) => ConversationScreen(id: int.tryParse(state.pathParameters['id'] ?? '') ?? 0),
    ),
  ],
);

class FlatXHubApp extends ConsumerStatefulWidget {
  const FlatXHubApp({super.key});

  @override
  ConsumerState<FlatXHubApp> createState() => _FlatXHubAppState();
}

class _FlatXHubAppState extends ConsumerState<FlatXHubApp> with WidgetsBindingObserver {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    // Nothing else re-syncs "did my own account change while I wasn't
    // looking" — a PM approving your rental application attaches the tenant
    // role server-side, an admin approving a PM application attaches
    // property_manager, but the already-running app is still holding
    // whichever AppUser it fetched at last login/restore. Without this,
    // isTenantProvider/isPropertyManagerProvider stay stale, the relevant
    // tab never appears, and the /tenant route's own redirect guard would
    // keep bouncing a genuinely-approved tenant away from it. Foregrounding
    // is the one moment that's actually likely to follow "I got a
    // notification, let me open the app," so it's the right, general place
    // for this rather than bolting a refresh onto every screen that might
    // be the first thing someone taps.
    if (state == AppLifecycleState.resumed) {
      ref.read(sessionProvider.notifier).refresh();
    }
  }

  @override
  Widget build(BuildContext context) {
    // Restores any saved token before the first screen paints.
    ref.watch(sessionProvider);
    final phoneRequired = ref.watch(phoneRequiredProvider);

    return MaterialApp.router(
      title: AppConfig.appName,
      debugShowCheckedModeBanner: false,
      theme: buildTheme(),
      routerConfig: _router,
      builder: (context, child) => Stack(
        children: [
          ?child,
          if (phoneRequired) const PhoneRequiredGate(),
        ],
      ),
    );
  }
}

class _Shell extends ConsumerWidget {
  const _Shell({required this.shell});

  final StatefulNavigationShell shell;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    // Listing creation requires the property_manager (or admin) role — a
    // plain signed-in user would just get a 403, so the FAB only appears for
    // PMs/admins, matching what the API actually allows (RbacAuthorizationTest).
    final canPost = ref.watch(canPostListingProvider);
    final isTenant = ref.watch(isTenantProvider);

    // Branch indices are fixed by the router above: 0 Explore, 1 Saved,
    // 2 Interested, 3 Messages, 4 My Tenancy, 5 Profile. My Tenancy (4) is
    // the only one that's conditionally hidden from the bottom bar.
    final branchForVisible = [0, 1, 2, 3, if (isTenant) 4, 5];
    final visibleForBranch = {for (var i = 0; i < branchForVisible.length; i++) branchForVisible[i]: i};
    final currentVisibleIndex = visibleForBranch[shell.currentIndex] ?? 0;

    return Scaffold(
      body: shell,
      floatingActionButton: shell.currentIndex == 0 && canPost
          ? FloatingActionButton.extended(
              backgroundColor: Brand.charcoal,
              foregroundColor: Colors.white,
              onPressed: () => context.push('/post'),
              icon: const Icon(Icons.add, size: 20),
              label: const Text('Post', style: TextStyle(fontWeight: FontWeight.w700)),
            )
          : null,
      bottomNavigationBar: BottomNavigationBar(
        type: BottomNavigationBarType.fixed,
        currentIndex: currentVisibleIndex,
        onTap: (visibleIndex) {
          final branchIndex = branchForVisible[visibleIndex];
          shell.goBranch(branchIndex, initialLocation: branchIndex == shell.currentIndex);
        },
        items: [
          const BottomNavigationBarItem(icon: Icon(Icons.search), label: 'Explore'),
          const BottomNavigationBarItem(icon: Icon(Icons.favorite_border), label: 'Saved'),
          const BottomNavigationBarItem(icon: Icon(Icons.chat_bubble_outline), label: 'Interested'),
          const BottomNavigationBarItem(icon: Icon(Icons.forum_outlined), label: 'Messages'),
          if (isTenant) const BottomNavigationBarItem(icon: Icon(Icons.home_work_outlined), label: 'My Tenancy'),
          const BottomNavigationBarItem(icon: Icon(Icons.person_outline), label: 'Profile'),
        ],
      ),
    );
  }
}
