int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/conversations.ts.
class ConversationSummary {
  ConversationSummary({
    required this.id,
    required this.otherParticipantId,
    required this.otherParticipantName,
    required this.lastMessage,
    required this.lastMessageAt,
    required this.unreadCount,
  });

  final int id;
  final int? otherParticipantId;
  final String? otherParticipantName;
  final String? lastMessage;
  final String lastMessageAt;
  final int unreadCount;

  factory ConversationSummary.fromJson(Map<String, dynamic> j) {
    final other = (j['other_participant'] as Map?)?.cast<String, dynamic>();
    return ConversationSummary(
      id: _toIntOr(j['id'], 0),
      otherParticipantId: _toInt(other?['id']),
      otherParticipantName: other?['name'] as String?,
      lastMessage: j['last_message'] as String?,
      lastMessageAt: j['last_message_at'] as String? ?? '',
      unreadCount: _toIntOr(j['unread_count'], 0),
    );
  }
}

class ConversationMessage {
  ConversationMessage({
    required this.id,
    required this.senderId,
    required this.senderName,
    required this.body,
    required this.attachmentUrl,
    required this.isMine,
    required this.isRead,
    required this.createdAt,
  });

  final int id;
  final int senderId;
  final String? senderName;
  final String body;
  final String? attachmentUrl;
  final bool isMine;
  final bool isRead;
  final String createdAt;

  factory ConversationMessage.fromJson(Map<String, dynamic> j) => ConversationMessage(
        id: _toIntOr(j['id'], 0),
        senderId: _toIntOr(j['sender_id'], 0),
        senderName: j['sender_name'] as String?,
        body: j['body'] as String? ?? '',
        attachmentUrl: j['attachment_url'] as String?,
        isMine: j['is_mine'] as bool? ?? false,
        isRead: j['is_read'] as bool? ?? false,
        createdAt: j['created_at'] as String? ?? '',
      );
}

class ConversationParticipant {
  ConversationParticipant({required this.id, required this.name});
  final int id;
  final String name;

  factory ConversationParticipant.fromJson(Map<String, dynamic> j) =>
      ConversationParticipant(id: _toIntOr(j['id'], 0), name: j['name'] as String? ?? '');
}

class ConversationDetail {
  ConversationDetail({required this.id, required this.participants, required this.messages});

  final int id;
  final List<ConversationParticipant> participants;
  final List<ConversationMessage> messages;

  factory ConversationDetail.fromJson(Map<String, dynamic> j) => ConversationDetail(
        id: _toIntOr(j['id'], 0),
        participants: (j['participants'] as List? ?? const [])
            .map((e) => ConversationParticipant.fromJson((e as Map).cast<String, dynamic>()))
            .toList(),
        messages: (j['messages'] as List? ?? const [])
            .map((e) => ConversationMessage.fromJson((e as Map).cast<String, dynamic>()))
            .toList(),
      );
}
