import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../models/conversation.dart';
import '../providers/providers.dart';
import '../widgets/common.dart';

/// Mirrors webapp/src/pages/user/Messages.tsx's thread pane — a real chat
/// screen with an image attachment picker (camera or gallery), better suited
/// to a phone than the web's plain file input.
class ConversationScreen extends ConsumerStatefulWidget {
  const ConversationScreen({super.key, required this.id});

  final int id;

  @override
  ConsumerState<ConversationScreen> createState() => _ConversationScreenState();
}

class _ConversationScreenState extends ConsumerState<ConversationScreen> {
  final _draftCtrl = TextEditingController();
  File? _attachment;
  bool _sending = false;

  @override
  void initState() {
    super.initState();
    // Mirrors the web's markRead-on-open effect. Skipped for a signed-out
    // deep link — build() below shows a sign-in prompt instead, and this
    // would just be a doomed 401 call otherwise.
    if (ref.read(isSignedInProvider)) {
      ref.read(messagesApiProvider).markRead(widget.id);
    }
  }

  @override
  void dispose() {
    _draftCtrl.dispose();
    super.dispose();
  }

  Future<void> _pickAttachment() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (ctx) => SafeArea(
        child: Wrap(children: [
          ListTile(
            leading: const Icon(Icons.photo_camera_outlined),
            title: const Text('Camera'),
            onTap: () => Navigator.pop(ctx, ImageSource.camera),
          ),
          ListTile(
            leading: const Icon(Icons.photo_library_outlined),
            title: const Text('Gallery'),
            onTap: () => Navigator.pop(ctx, ImageSource.gallery),
          ),
        ]),
      ),
    );
    if (source == null) return;
    final picked = await ImagePicker().pickImage(source: source, imageQuality: 82, maxWidth: 1600);
    if (picked != null) setState(() => _attachment = File(picked.path));
  }

  Future<void> _send() async {
    final body = _draftCtrl.text.trim();
    if (body.isEmpty && _attachment == null) return;
    setState(() => _sending = true);
    try {
      await ref.read(messagesApiProvider).send(widget.id, body, attachment: _attachment);
      _draftCtrl.clear();
      setState(() => _attachment = null);
      ref.invalidate(conversationThreadProvider(widget.id));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (!ref.watch(isSignedInProvider)) {
      return Scaffold(
        appBar: AppBar(title: const Text('Conversation')),
        body: EmptyState(
          icon: Icons.lock_open_rounded,
          title: 'Sign in to view this conversation',
          message: 'Browsing is always free — sign in only when you want to act.',
          actionLabel: 'Sign in',
          onAction: () => context.push('/login'),
        ),
      );
    }

    final thread = ref.watch(conversationThreadProvider(widget.id));
    final me = ref.watch(currentUserProvider);

    return Scaffold(
      appBar: AppBar(
        title: thread.maybeWhen(
          data: (t) => Text(t.participants.firstWhere((p) => p.id != me?.id, orElse: () => t.participants.first).name),
          orElse: () => const Text('Conversation'),
        ),
      ),
      body: Column(
        children: [
          Expanded(
            child: thread.when(
              loading: () => const Center(child: CircularProgressIndicator()),
              error: (e, _) => ErrorState(
                message: e is ApiException ? e.message : '$e',
                onRetry: () => ref.invalidate(conversationThreadProvider(widget.id)),
              ),
              data: (t) => ListView.builder(
                padding: const EdgeInsets.all(14),
                itemCount: t.messages.length,
                itemBuilder: (_, i) => _MessageBubble(message: t.messages[i]),
              ),
            ),
          ),
          SafeArea(
            top: false,
            child: Padding(
              padding: const EdgeInsets.all(10),
              child: Column(
                children: [
                  if (_attachment != null)
                    Container(
                      margin: const EdgeInsets.only(bottom: 8),
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 6),
                      decoration: BoxDecoration(color: Brand.canvas, borderRadius: BorderRadius.circular(10)),
                      child: Row(
                        children: [
                          const Icon(Icons.image_outlined, size: 16, color: Brand.charcoalSoft),
                          const SizedBox(width: 6),
                          Expanded(
                              child: Text(_attachment!.path.split(Platform.pathSeparator).last,
                                  overflow: TextOverflow.ellipsis, style: const TextStyle(fontSize: 12))),
                          IconButton(
                            icon: const Icon(Icons.close, size: 16),
                            onPressed: () => setState(() => _attachment = null),
                            padding: EdgeInsets.zero,
                            constraints: const BoxConstraints(),
                          ),
                        ],
                      ),
                    ),
                  Row(
                    children: [
                      IconButton(icon: const Icon(Icons.attach_file), onPressed: _sending ? null : _pickAttachment),
                      Expanded(
                        child: TextField(
                          controller: _draftCtrl,
                          decoration: const InputDecoration(hintText: 'Type a message…'),
                          onSubmitted: (_) => _sending ? null : _send(),
                        ),
                      ),
                      const SizedBox(width: 6),
                      IconButton.filled(
                        icon: _sending
                            ? const SizedBox(
                                width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white))
                            : const Icon(Icons.send),
                        onPressed: _sending ? null : _send,
                      ),
                    ],
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _MessageBubble extends StatelessWidget {
  const _MessageBubble({required this.message});

  final ConversationMessage message;

  @override
  Widget build(BuildContext context) {
    final isImage = message.attachmentUrl != null &&
        RegExp(r'\.(png|jpe?g|gif|webp)$', caseSensitive: false).hasMatch(message.attachmentUrl!);

    return Align(
      alignment: message.isMine ? Alignment.centerRight : Alignment.centerLeft,
      child: Container(
        constraints: BoxConstraints(maxWidth: MediaQuery.of(context).size.width * 0.72),
        margin: const EdgeInsets.only(bottom: 10),
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 10),
        decoration: BoxDecoration(
          color: message.isMine ? Brand.amber : Brand.canvas,
          borderRadius: BorderRadius.circular(16),
        ),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if (message.body.isNotEmpty)
              Text(message.body, style: TextStyle(fontSize: 14, color: message.isMine ? Brand.charcoal : Brand.ink)),
            if (message.attachmentUrl != null) ...[
              if (message.body.isNotEmpty) const SizedBox(height: 6),
              if (isImage)
                ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: Image.network(message.attachmentUrl!, height: 140, fit: BoxFit.cover),
                )
              else
                InkWell(
                  onTap: () {}, // Opening in an external viewer is a small later polish item.
                  child: Text('Download attachment',
                      style: TextStyle(
                          fontSize: 13,
                          decoration: TextDecoration.underline,
                          color: message.isMine ? Brand.charcoal : Brand.ink)),
                ),
            ],
          ],
        ),
      ),
    );
  }
}
