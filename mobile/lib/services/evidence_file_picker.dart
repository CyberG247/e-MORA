import 'package:file_picker/file_picker.dart';

class PickedEvidenceFile {
  const PickedEvidenceFile({
    required this.filename,
    required this.mimeType,
    required this.bytes,
  });

  final String filename;
  final String mimeType;
  final List<int> bytes;
}

String inferEvidenceMimeType(String filename) {
  final lower = filename.toLowerCase();
  if (lower.endsWith('.png')) return 'image/png';
  if (lower.endsWith('.pdf')) return 'application/pdf';
  if (lower.endsWith('.mp4')) return 'video/mp4';
  return 'image/jpeg';
}

Future<PickedEvidenceFile?> pickEvidenceFile() async {
  final result = await FilePicker.pickFiles(
    type: FileType.custom,
    allowedExtensions: const ['jpg', 'jpeg', 'png', 'pdf', 'mp4'],
    withData: true,
  );
  if (result == null || result.files.isEmpty) return null;

  final file = result.files.first;
  final bytes = file.bytes ?? await file.xFile.readAsBytes();
  if (bytes.isEmpty) return null;

  final name = file.name.trim().isNotEmpty ? file.name.trim() : 'evidence.jpg';
  return PickedEvidenceFile(
    filename: name,
    mimeType: inferEvidenceMimeType(name),
    bytes: bytes,
  );
}
