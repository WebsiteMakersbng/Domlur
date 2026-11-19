int? _toInt(dynamic v) {
  if (v == null) return null;
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse(v.toString());
}

int _toIntOr(dynamic v, int fallback) => _toInt(v) ?? fallback;

/// Mirrors webapp/src/api/maintenanceTickets.ts's MaintenanceTicket.
class MaintenanceTicket {
  MaintenanceTicket({
    required this.id,
    required this.listingId,
    required this.listingTitle,
    required this.tenantId,
    required this.tenantName,
    required this.category,
    required this.description,
    required this.urgency,
    required this.status,
    required this.assignedTo,
    required this.assigneeName,
    required this.acceptedAt,
    required this.technicianNotes,
    required this.photos,
    required this.createdAt,
  });

  final int id;
  final int listingId;
  final String? listingTitle;
  final int? tenantId;
  final String? tenantName;
  final String category;
  final String description;
  final String urgency;
  final String status;
  final int? assignedTo;
  final String? assigneeName;
  final String? acceptedAt;
  final String? technicianNotes;
  final List<String> photos;
  final String createdAt;

  static const openStatuses = ['open', 'assigned', 'accepted', 'in_progress', 'waiting_parts'];
  bool get isOpen => openStatuses.contains(status);

  factory MaintenanceTicket.fromJson(Map<String, dynamic> j) => MaintenanceTicket(
        id: _toIntOr(j['id'], 0),
        listingId: _toIntOr(j['listing_id'], 0),
        listingTitle: j['listing_title'] as String?,
        tenantId: _toInt(j['tenant_id']),
        tenantName: j['tenant_name'] as String?,
        category: j['category'] as String? ?? '',
        description: j['description'] as String? ?? '',
        urgency: j['urgency'] as String? ?? 'medium',
        status: j['status'] as String? ?? 'open',
        assignedTo: _toInt(j['assigned_to']),
        assigneeName: j['assignee_name'] as String?,
        acceptedAt: j['accepted_at'] as String?,
        technicianNotes: j['technician_notes'] as String?,
        photos: (j['photos'] as List? ?? const []).map((e) => e.toString()).toList(),
        createdAt: j['created_at'] as String? ?? '',
      );
}
