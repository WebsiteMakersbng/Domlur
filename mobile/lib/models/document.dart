int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/documents.ts's DocumentRecord — kept field-for-field
/// identical to the web type on purpose, so a future backend change only
/// needs updating in one place per client, not re-deriving the shape.
class AppDocument {
  AppDocument({
    required this.id,
    required this.category,
    required this.originalName,
    required this.uploadedBy,
    required this.downloadUrl,
    required this.createdAt,
  });

  final int id;
  final String category;
  final String originalName;
  final String? uploadedBy;
  final String downloadUrl;
  final String createdAt;

  factory AppDocument.fromJson(Map<String, dynamic> j) => AppDocument(
        id: _toIntOr(j['id'], 0),
        category: j['category'] as String? ?? 'other',
        originalName: j['original_name'] as String? ?? 'Document',
        uploadedBy: j['uploaded_by'] as String?,
        downloadUrl: j['download_url'] as String? ?? '',
        createdAt: j['created_at'] as String? ?? '',
      );
}
