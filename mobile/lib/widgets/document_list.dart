import 'dart:io';
import 'dart:typed_data';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:image_picker/image_picker.dart';
import 'package:share_plus/share_plus.dart';

import '../core/api_client.dart';
import '../core/theme.dart';
import '../models/document.dart';
import '../providers/providers.dart';
import 'common.dart';

const _categoryLabels = {
  'property_document': 'Property document',
  'lease_agreement': 'Lease agreement',
  'id_proof': 'ID proof',
  'other': 'Other',
};

enum DocumentKind { listing, lease }

final _listingDocumentsProvider = FutureProvider.family<List<AppDocument>, int>(
  (ref, listingId) => ref.read(documentsApiProvider).listingList(listingId),
);

final _leaseDocumentsProvider = FutureProvider.family<List<AppDocument>, int>(
  (ref, leaseId) => ref.read(documentsApiProvider).leaseList(leaseId),
);

/// Mirrors webapp/src/components/DocumentList.tsx. One upload path — camera
/// or gallery via image_picker, same honestly-scoped gap as the KYC
/// uploader — rather than a generic file picker: this app has no
/// file_picker dependency, and lease agreements/property documents are
/// realistically photographed or already handled from the web app, not
/// authored on a phone.
class DocumentList extends ConsumerStatefulWidget {
  const DocumentList({super.key, required this.kind, required this.id, this.scrollController});

  final DocumentKind kind;
  final int id;
  final ScrollController? scrollController;

  @override
  ConsumerState<DocumentList> createState() => _DocumentListState();
}

class _DocumentListState extends ConsumerState<DocumentList> {
  String _category = 'other';
  bool _uploading = false;
  String? _error;

  FutureProviderFamily<List<AppDocument>, int> get _provider =>
      widget.kind == DocumentKind.listing ? _listingDocumentsProvider : _leaseDocumentsProvider;

  Future<void> _upload() async {
    final picked = await showModalBottomSheet<ImageSource>(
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
    if (picked == null) return;
    final file = await ImagePicker().pickImage(source: picked, imageQuality: 85, maxWidth: 2000);
    if (file == null) return;

    setState(() {
      _uploading = true;
      _error = null;
    });
    try {
      final api = ref.read(documentsApiProvider);
      final imageFile = File(file.path);
      widget.kind == DocumentKind.listing
          ? await api.listingUpload(widget.id, imageFile, _category)
          : await api.leaseUpload(widget.id, imageFile, _category);
      ref.invalidate(_provider(widget.id));
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _uploading = false);
    }
  }

  Future<void> _remove(int id) async {
    try {
      await ref.read(documentsApiProvider).remove(id);
      ref.invalidate(_provider(widget.id));
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  Future<void> _open(AppDocument doc) async {
    try {
      final bytes = await ref.read(documentsApiProvider).download(doc);
      if (!mounted) return;
      final isImage = (bytes.contentType ?? '').startsWith('image/');
      if (isImage) {
        showDialog(
          context: context,
          builder: (_) => Dialog(
            child: InteractiveViewer(child: Image.memory(Uint8List.fromList(bytes.bytes))),
          ),
        );
      } else {
        final filename = doc.originalName.isNotEmpty ? doc.originalName : (bytes.filename ?? 'document.pdf');
        final tempDir = Directory.systemTemp;
        final tempFile = File('${tempDir.path}/$filename');
        await tempFile.writeAsBytes(bytes.bytes);

        if (!mounted) return;
        showDialog(
          context: context,
          builder: (dialogCtx) => AlertDialog(
            shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
            title: const Row(
              children: [
                Icon(Icons.picture_as_pdf, color: Brand.danger, size: 26),
                SizedBox(width: 10),
                Expanded(
                  child: Text('PDF Document', style: TextStyle(fontSize: 16, fontWeight: FontWeight.w800)),
                ),
              ],
            ),
            content: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  filename,
                  style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 13.5),
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                const SizedBox(height: 6),
                Text(
                  'Size: ${(bytes.bytes.length / 1024).toStringAsFixed(1)} KB',
                  style: const TextStyle(color: Brand.muted, fontSize: 12),
                ),
                const SizedBox(height: 14),
                const Text(
                  'Open with your phone’s PDF viewer or share the file.',
                  style: TextStyle(color: Brand.charcoalSoft, fontSize: 13),
                ),
              ],
            ),
            actions: [
              TextButton(
                onPressed: () => Navigator.pop(dialogCtx),
                child: const Text('Close'),
              ),
              ElevatedButton.icon(
                onPressed: () async {
                  Navigator.pop(dialogCtx);
                  await SharePlus.instance.share(
                    ShareParams(
                      files: [XFile(tempFile.path, mimeType: 'application/pdf')],
                      subject: filename,
                    ),
                  );
                },
                icon: const Icon(Icons.open_in_new, size: 18),
                label: const Text('Open / View PDF'),
              ),
            ],
          ),
        );
      }
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } catch (e) {
      if (mounted) showSnack(context, 'Could not open document: $e', error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final documents = ref.watch(_provider(widget.id));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Row(
          children: [
            Expanded(
              child: Text(
                widget.kind == DocumentKind.listing ? 'Listing Documents' : 'Lease Documents',
                style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800, color: Brand.ink),
              ),
            ),
            IconButton(
              onPressed: () => Navigator.pop(context),
              icon: const Icon(Icons.close, size: 20),
              padding: EdgeInsets.zero,
              constraints: const BoxConstraints(),
            ),
          ],
        ),
        const SizedBox(height: 14),
        if (_error != null) ...[
          Container(
            padding: const EdgeInsets.all(8),
            decoration: BoxDecoration(color: Brand.danger.withValues(alpha: 0.1), borderRadius: BorderRadius.circular(8)),
            child: Text(_error!, style: const TextStyle(fontSize: 12, color: Brand.danger)),
          ),
          const SizedBox(height: 10),
        ],
        Row(
          children: [
            Expanded(
              child: DropdownButtonFormField<String>(
                initialValue: _category,
                isExpanded: true,
                isDense: true,
                decoration: const InputDecoration(
                  contentPadding: EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                ),
                items: [for (final e in _categoryLabels.entries) DropdownMenuItem(value: e.key, child: Text(e.value))],
                onChanged: (v) => setState(() => _category = v ?? _category),
              ),
            ),
            const SizedBox(width: 8),
            ElevatedButton.icon(
              onPressed: _uploading ? null : _upload,
              style: ElevatedButton.styleFrom(
                minimumSize: const Size(100, 44),
                padding: const EdgeInsets.symmetric(horizontal: 12),
              ),
              icon: _uploading
                  ? const SizedBox(width: 14, height: 14, child: CircularProgressIndicator(strokeWidth: 2, color: Brand.charcoal))
                  : const Icon(Icons.upload_file_outlined, size: 16),
              label: Text(_uploading ? 'Uploading…' : 'Upload', style: const TextStyle(fontSize: 13)),
            ),
          ],
        ),
        const SizedBox(height: 14),
        Expanded(
          child: documents.when(
            loading: () => const Center(child: CircularProgressIndicator(color: Brand.amber)),
            error: (e, _) => Text(e is ApiException ? e.message : '$e', style: const TextStyle(color: Brand.danger)),
            data: (list) => list.isEmpty
                ? const Text('No documents uploaded yet.', style: TextStyle(fontSize: 12.5, color: Brand.muted))
                : ListView.separated(
                    controller: widget.scrollController,
                    itemCount: list.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (_, i) {
                      final doc = list[i];
                      return Container(
                        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
                        decoration: BoxDecoration(color: Brand.canvas, borderRadius: BorderRadius.circular(10)),
                        child: Row(
                          children: [
                            Expanded(
                              child: InkWell(
                                onTap: () => _open(doc),
                                child: Text(
                                  doc.originalName,
                                  style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, decoration: TextDecoration.underline),
                                  overflow: TextOverflow.ellipsis,
                                ),
                              ),
                            ),
                            const SizedBox(width: 8),
                            Text(_categoryLabels[doc.category] ?? doc.category,
                                style: const TextStyle(fontSize: 11, color: Brand.muted)),
                            const SizedBox(width: 8),
                            InkWell(
                              onTap: () => _remove(doc.id),
                              child: const Text('Remove',
                                  style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, color: Brand.danger)),
                            ),
                          ],
                        ),
                      );
                    },
                  ),
          ),
        ),
      ],
    );
  }
}
