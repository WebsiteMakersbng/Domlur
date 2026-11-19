import 'dart:io';

import 'package:dio/dio.dart';

import '../core/api_client.dart';
import '../models/document.dart';

/// Mirrors webapp/src/api/documents.ts's documentsApi 1:1 — same method
/// names, same endpoints, same categories. Keeping the two in lockstep means
/// a future backend change (new category, new parent type) is a small,
/// symmetric diff on both sides instead of two independently-drifting clients.
const documentCategories = ['property_document', 'lease_agreement', 'id_proof', 'other'];

class DocumentsApi {
  const DocumentsApi._();
  static const instance = DocumentsApi._();

  ApiClient get _c => ApiClient.instance;

  Future<List<AppDocument>> listingList(int listingId) async {
    final r = await _c.get('/listings/$listingId/documents');
    return r.list.map(AppDocument.fromJson).toList();
  }

  Future<AppDocument> listingUpload(int listingId, File file, String category) async {
    final form = FormData.fromMap({
      'file': await MultipartFile.fromFile(file.path),
      'category': category,
    });
    return AppDocument.fromJson((await _c.postMultipart('/listings/$listingId/documents', form)).map);
  }

  Future<List<AppDocument>> leaseList(int leaseId) async {
    final r = await _c.get('/leases/$leaseId/documents');
    return r.list.map(AppDocument.fromJson).toList();
  }

  Future<AppDocument> leaseUpload(int leaseId, File file, String category) async {
    final form = FormData.fromMap({
      'file': await MultipartFile.fromFile(file.path),
      'category': category,
    });
    return AppDocument.fromJson((await _c.postMultipart('/leases/$leaseId/documents', form)).map);
  }

  Future<void> remove(int id) => _c.delete('/documents/$id');

  /// Documents live on the private disk, so this needs the bearer token —
  /// same reusable primitive KYC/maintenance-photo viewing uses. The caller
  /// decides what to do with the bytes (open a viewer, offer a save sheet);
  /// this layer only knows how to fetch them.
  Future<BinaryResult> download(AppDocument document) => _c.getBytes(document.downloadUrl);
}
