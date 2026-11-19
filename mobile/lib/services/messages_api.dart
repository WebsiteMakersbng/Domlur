import 'dart:io';

import 'package:dio/dio.dart';

import '../core/api_client.dart';
import '../models/conversation.dart';

/// Mirrors webapp/src/api/conversations.ts — real threaded messaging, not a
/// canned-reply fake.
class MessagesApi {
  const MessagesApi._();
  static const instance = MessagesApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<ConversationSummary>> list() async {
    final r = await _c.get('/conversations');
    return r.list.map(ConversationSummary.fromJson).toList();
  }

  Future<ConversationSummary> start(int recipientId, String body) async =>
      ConversationSummary.fromJson((await _c.post('/conversations', body: {
        'recipient_id': recipientId,
        'body': body,
      })).map);

  Future<ConversationDetail> get(int id) async => ConversationDetail.fromJson((await _c.get('/conversations/$id')).map);

  Future<ConversationMessage> send(int id, String body, {File? attachment}) async {
    if (attachment == null) {
      return ConversationMessage.fromJson((await _c.post('/conversations/$id/messages', body: {'body': body})).map);
    }
    final form = FormData();
    if (body.isNotEmpty) form.fields.add(MapEntry('body', body));
    form.files.add(MapEntry('attachment', await MultipartFile.fromFile(attachment.path)));
    return ConversationMessage.fromJson((await _c.postMultipart('/conversations/$id/messages', form)).map);
  }

  Future<void> markRead(int id) => _c.post('/conversations/$id/read');
}
