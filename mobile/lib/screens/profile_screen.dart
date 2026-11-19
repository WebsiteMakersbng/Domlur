import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../core/config.dart';
import '../core/theme.dart';
import '../models/user.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

const _notificationTypes = [
  ('application_status', 'Application updates'),
  ('lease', 'Lease updates'),
  ('visit', 'Visit requests and confirmations'),
  ('maintenance', 'Maintenance updates'),
  ('announcement', 'Announcements from my PM'),
  ('kyc', 'KYC updates'),
];

class ProfileScreen extends ConsumerWidget {
  const ProfileScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(currentUserProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Profile')),
      body: user == null
          ? EmptyState(
              icon: Icons.person_outline,
              title: 'You are browsing as a guest',
              message: 'Sign in to apply, save homes, and message owners.',
              actionLabel: 'Sign in',
              onAction: () => context.push('/login'),
            )
          : ListView(
              padding: const EdgeInsets.fromLTRB(18, 18, 18, 32),
              children: [
                Container(
                  padding: const EdgeInsets.all(18),
                  decoration: BoxDecoration(
                    color: Brand.charcoal,
                    borderRadius: BorderRadius.circular(16),
                  ),
                  child: Row(
                    children: [
                      CircleAvatar(
                        radius: 28,
                        backgroundColor: Brand.amber,
                        child: Text(user.initial,
                            style: const TextStyle(
                                fontSize: 22, fontWeight: FontWeight.w800, color: Brand.charcoal)),
                      ),
                      const SizedBox(width: 16),
                      Expanded(
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Row(
                              children: [
                                Flexible(
                                  child: Text(user.name,
                                      style: const TextStyle(
                                          color: Colors.white, fontSize: 17, fontWeight: FontWeight.w800),
                                      overflow: TextOverflow.ellipsis),
                                ),
                                if (user.isVerified) ...[
                                  const SizedBox(width: 6),
                                  const Icon(Icons.verified, size: 16, color: Brand.amber),
                                ],
                              ],
                            ),
                            const SizedBox(height: 3),
                            Text(
                              user.email ?? user.phone ?? '',
                              style: const TextStyle(color: Colors.white70, fontSize: 13),
                            ),
                            if (user.roles.isNotEmpty) ...[
                              const SizedBox(height: 6),
                              Wrap(
                                spacing: 6,
                                runSpacing: 6,
                                children: [
                                  for (final role in user.roles)
                                    Container(
                                      padding: const EdgeInsets.symmetric(horizontal: 9, vertical: 3),
                                      decoration: BoxDecoration(
                                        color: Colors.white24,
                                        borderRadius: BorderRadius.circular(20),
                                      ),
                                      child: Text(
                                        role.replaceAll('_', ' '),
                                        style: const TextStyle(
                                            fontSize: 10.5, fontWeight: FontWeight.w700, color: Colors.white),
                                      ),
                                    ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      ),
                    ],
                  ),
                ),

                const SizedBox(height: 22),
                _Tile(
                  icon: Icons.favorite_border,
                  label: 'Saved homes',
                  onTap: () => context.push('/favorites'),
                ),
                _Tile(
                  icon: Icons.article_outlined,
                  label: 'My applications',
                  onTap: () => context.push('/applications'),
                ),
                _Tile(
                  icon: Icons.mail_outline,
                  label: 'Interested properties',
                  onTap: () => context.push('/interested'),
                ),
                _Tile(
                  icon: Icons.chat_bubble_outline,
                  label: 'Messages',
                  onTap: () => context.push('/messages'),
                ),
                _Tile(
                  icon: Icons.event_outlined,
                  label: 'Visit requests',
                  onTap: () => context.push('/visits'),
                ),
                _Tile(
                  icon: Icons.notifications_none,
                  label: 'Notifications',
                  onTap: () => context.push('/notifications'),
                ),
                if (user.isPropertyManager) ...[
                  const SizedBox(height: 4),
                  _Tile(
                    icon: Icons.dashboard_customize_outlined,
                    label: 'PM Dashboard',
                    onTap: () => context.push('/pm'),
                  ),
                ] else ...[
                  const SizedBox(height: 4),
                  _Tile(
                    icon: Icons.storefront_outlined,
                    label: 'Become a property manager',
                    onTap: () => context.push('/become-pm'),
                  ),
                ],

                const SizedBox(height: 22),
                const Text('Notifications', style: TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700)),
                const SizedBox(height: 10),
                _NotificationPreferences(user: user),

                const SizedBox(height: 22),
                OutlinedButton.icon(
                  onPressed: () async {
                    await ref.read(sessionProvider.notifier).signOut();
                    ref.invalidate(favoritesProvider);
                    ref.invalidate(myListingsProvider);
                    if (context.mounted) showSnack(context, 'Signed out');
                  },
                  icon: const Icon(Icons.logout, size: 18),
                  label: const Text('Sign out'),
                ),

                const SizedBox(height: 28),
                Center(
                  child: Column(
                    children: [
                      Image.asset(AppConfig.wordmark, height: 26, fit: BoxFit.contain),
                      const SizedBox(height: 8),
                      const Text(AppConfig.tagline, style: TextStyle(fontSize: 11.5, color: Brand.muted)),
                    ],
                  ),
                ),
              ],
            ),
    );
  }
}

class _NotificationPreferences extends ConsumerStatefulWidget {
  const _NotificationPreferences({required this.user});

  final AppUser user;

  @override
  ConsumerState<_NotificationPreferences> createState() => _NotificationPreferencesState();
}

class _NotificationPreferencesState extends ConsumerState<_NotificationPreferences> {
  late Map<String, bool> _prefs = Map.of(widget.user.notificationPreferences);
  bool _saving = false;

  Future<void> _toggle(String key, bool value) async {
    final previous = Map.of(_prefs);
    setState(() {
      _prefs[key] = value;
      _saving = true;
    });
    try {
      await ref.read(authApiProvider).updateNotificationPreferences(_prefs);
    } catch (_) {
      if (mounted) setState(() => _prefs = previous);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Brand.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(14),
        side: const BorderSide(color: Brand.hairline),
      ),
      child: Opacity(
        opacity: _saving ? 0.6 : 1,
        child: Column(
          children: [
            for (final (key, label) in _notificationTypes)
              SwitchListTile(
                value: _prefs[key] ?? true,
                onChanged: _saving ? null : (v) => _toggle(key, v),
                title: Text(label, style: const TextStyle(fontSize: 13.5, fontWeight: FontWeight.w600)),
                activeThumbColor: Brand.amber,
                contentPadding: const EdgeInsets.symmetric(horizontal: 16),
              ),
          ],
        ),
      ),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.icon, required this.label, required this.onTap});

  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 10),
      child: Material(
        color: Brand.surface,
        borderRadius: BorderRadius.circular(12),
        child: InkWell(
          onTap: onTap,
          borderRadius: BorderRadius.circular(12),
          child: Container(
            padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
            decoration: BoxDecoration(
              border: Border.all(color: Brand.hairline),
              borderRadius: BorderRadius.circular(12),
            ),
            child: Row(
              children: [
                Icon(icon, size: 20, color: Brand.charcoalSoft),
                const SizedBox(width: 14),
                Expanded(
                  child: Text(label, style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w600)),
                ),
                const SizedBox(width: 6),
                const Icon(Icons.chevron_right, size: 20, color: Brand.muted),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
