import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api_client.dart';
import '../../core/formatters.dart';
import '../../core/theme.dart';
import '../../models/lead.dart';
import '../../providers/providers.dart';
import '../../widgets/common.dart';
import 'pm_widgets.dart';

/// Mirrors webapp/src/pages/pm/PmLeads.tsx.
class PmLeadsTab extends ConsumerStatefulWidget {
  const PmLeadsTab({super.key});

  @override
  ConsumerState<PmLeadsTab> createState() => _PmLeadsTabState();
}

class _PmLeadsTabState extends ConsumerState<PmLeadsTab> {
  int? _messaging;

  Future<void> _message(Lead lead) async {
    if (lead.userId == null) return;
    setState(() => _messaging = lead.id);
    try {
      final conversation = await ref.read(messagesApiProvider).start(
            lead.userId!,
            'Hi ${lead.name}, thanks for your interest in "${lead.listingTitle ?? 'the listing'}".',
          );
      if (!mounted) return;
      context.push('/messages/${conversation.id}');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _messaging = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final leads = ref.watch(pmLeadsProvider);

    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 0),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const PmTabHeader(title: 'Leads & inquiries'),
          Expanded(
            child: PmAsyncList<Lead>(
              value: leads,
              onRefresh: () => ref.invalidate(pmLeadsProvider),
              emptyIcon: Icons.chat_bubble_outline,
              emptyTitle: 'No inquiries yet',
              emptyMessage: 'No inquiries on your properties yet.',
              itemBuilder: (context, lead) => PmCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Row(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: [
                              InkWell(
                                onTap: () => context.push('/listing/${lead.listingId}'),
                                child: Text(
                                  lead.listingTitle ?? 'Listing #${lead.listingId}',
                                  style: const TextStyle(fontSize: 14.5, fontWeight: FontWeight.w700, decoration: TextDecoration.underline),
                                ),
                              ),
                              const SizedBox(height: 3),
                              Text(
                                [
                                  lead.name,
                                  if (lead.userId != null) '(#${lead.userId})',
                                  if (lead.phone != null) '· ${lead.phone}',
                                ].join(' '),
                                style: const TextStyle(fontSize: 12.5, color: Brand.muted),
                              ),
                            ],
                          ),
                        ),
                        const SizedBox(width: 8),
                        PmStatusChip(lead.source, color: Brand.charcoalSoft),
                      ],
                    ),
                    if (lead.message != null && lead.message!.isNotEmpty) ...[
                      const SizedBox(height: 8),
                      Text(lead.message!, style: const TextStyle(fontSize: 13, color: Brand.charcoalSoft)),
                    ],
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            [
                              if (lead.preferredMoveDate != null) 'Preferred move-in ${shortDate(lead.preferredMoveDate)}',
                              shortDate(lead.createdAt),
                            ].join(' · '),
                            style: const TextStyle(fontSize: 11.5, color: Brand.muted),
                          ),
                        ),
                        if (lead.userId != null)
                          PmActionButton(
                            label: 'Message',
                            filled: true,
                            icon: Icons.chat_bubble_outline,
                            onPressed: _messaging == lead.id ? null : () => _message(lead),
                          ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }
}
