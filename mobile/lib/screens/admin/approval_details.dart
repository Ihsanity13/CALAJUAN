import 'dart:io';

import 'package:material_ui/material_ui.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:provider/provider.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';
import 'decision.dart';

// A BUSINESS TO VERIFY: who sent it, the business, the registration and the permit.
class OwnerApprovalScreen extends StatelessWidget {
  const OwnerApprovalScreen({super.key, required this.id, this.name});
  final int id;
  final String? name;

  @override
  Widget build(BuildContext context) {
    final api = context.read<AppState>().api;
    return Loader<Verification>(
      frame: pageFrame(name ?? 'Business'),
      load: () async => Verification.fromJson(Json.from((await api.get('/admin/approvals/owners/$id'))['data'])),
      builder: (context, v, reload) => _Page(
        title: v.businessName ?? name ?? 'Business',
        bottomBar: v.status == 'pending' ? DecisionBar(kind: Waiting.owner, id: v.id, name: v.businessName ?? 'this business') : null,
        children: [
          Text(v.businessName ?? '', style: Theme.of(context).textTheme.headlineMedium),
          const SizedBox(height: Space.s2),
          Row(
            children: [
              StatusBadge(v.status),
              if (v.updatedAt != null) ...[
                const SizedBox(width: Space.s2),
                Text('Sent ${formatDate(v.updatedAt)}', style: Theme.of(context).textTheme.bodySmall),
              ],
            ],
          ),
          const SizedBox(height: Space.s5),
          _Facts(title: 'The person', lines: [('Name', v.userName), ('Email', v.userEmail), ('Role', v.applicantRoleLabel)]),
          _Facts(
            title: 'The business',
            lines: [('Type', v.categoryName), ('Address', v.businessAddress), ('Phone', v.businessPhone)],
            action: v.businessPhone == null
                ? null
                : OutlinedButton.icon(
                    onPressed: () => launchUrl(Uri(scheme: 'tel', path: v.businessPhone!.replaceAll(RegExp(r'[^0-9+]'), ''))),
                    icon: const Icon(Icons.call_outlined, size: 18),
                    label: const Text('Call to confirm'),
                  ),
          ),
          _Facts(title: 'Registration', lines: [('Kind', v.registrationTypeLabel), ('Number', v.registrationNumber)]),
          Text('Permit or certificate', style: Theme.of(context).textTheme.titleLarge),
          const SizedBox(height: Space.s2),
          if (!v.hasDocument)
            const Notice(tone: NoticeTone.warning, icon: Icons.warning_amber_rounded, text: 'No document was uploaded.')
          else
            _Document(verificationId: v.id, isPdf: v.documentIsPdf),
        ],
      ),
    );
  }
}

// AN OWNER'S CHANGES TO A LIVE PLACE: each field, now and proposed.
class ChangeApprovalScreen extends StatelessWidget {
  const ChangeApprovalScreen({super.key, required this.id, this.name});
  final int id;
  final String? name;

  @override
  Widget build(BuildContext context) {
    final api = context.read<AppState>().api;
    return Loader<PlaceChange>(
      frame: pageFrame(name != null ? 'Changes to $name' : 'Changes'),
      load: () async => PlaceChange.fromJson(Json.from((await api.get('/admin/approvals/changes/$id'))['data'])),
      builder: (context, c, reload) {
        final theme = Theme.of(context);
        return _Page(
          title: 'Changes to ${c.placeName ?? name ?? 'a place'}',
          bottomBar: c.status == 'pending' ? DecisionBar(kind: Waiting.change, id: c.id, name: c.placeName ?? 'this place') : null,
          children: [
            Row(
              children: [
                SizedBox(
                  width: 64,
                  height: 64,
                  child: ClipRRect(
                    borderRadius: BorderRadius.circular(12),
                    child: PlacePhoto(url: c.placeCover, name: c.placeName ?? ''),
                  ),
                ),
                const SizedBox(width: Space.s3),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(c.placeName ?? '', style: theme.textTheme.titleLarge),
                      Text(
                        [
                          if (c.submittedBy != null) 'From ${c.submittedBy}',
                          if (c.submittedAt != null) formatDate(c.submittedAt),
                        ].join(' · '),
                        style: theme.textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
            if (c.placeId != null)
              Align(
                alignment: Alignment.centerLeft,
                child: TextButton.icon(
                  onPressed: () => Navigator.of(context).push(
                    MaterialPageRoute(
                      builder: (_) => PlaceScreen(placeId: c.placeId!, name: c.placeName),
                    ),
                  ),
                  icon: const Icon(Icons.open_in_new, size: 18),
                  label: const Text('See the live page'),
                ),
              ),
            const SizedBox(height: Space.s3),
            if (c.status != 'pending') ...[
              const Notice(icon: Icons.info_outline, text: 'These changes were already decided.'),
              const SizedBox(height: Space.s4),
            ],
            if (c.differences.isEmpty && c.images.isEmpty)
              const Notice(text: 'Nothing visible changes. The owner may have saved the same details again.')
            else
              for (final d in c.differences) _Difference(d),
            if (c.images.isNotEmpty) ...[
              const SizedBox(height: Space.s3),
              Text('New photos (${c.images.length})', style: theme.textTheme.titleLarge),
              const SizedBox(height: Space.s2),
              GridView.count(
                crossAxisCount: 3,
                shrinkWrap: true,
                physics: const NeverScrollableScrollPhysics(),
                mainAxisSpacing: Space.s2,
                crossAxisSpacing: Space.s2,
                children: [
                  for (final img in c.images)
                    ClipRRect(
                      borderRadius: BorderRadius.circular(10),
                      child: PlacePhoto(url: img.url, name: ''),
                    ),
                ],
              ),
            ],
          ],
        );
      },
    );
  }
}

// ---- Pieces ----

class _Page extends StatelessWidget {
  const _Page({required this.title, required this.children, this.bottomBar});
  final String title;
  final List<Widget> children;
  final Widget? bottomBar;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: Text(title, overflow: TextOverflow.ellipsis)),
    bottomNavigationBar: bottomBar,
    body: ListView(padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, Space.s6), children: children),
  );
}

class _Facts extends StatelessWidget {
  const _Facts({required this.title, required this.lines, this.action});
  final String title;
  final List<(String, String?)> lines;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s5),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(title, style: theme.textTheme.titleLarge),
          const SizedBox(height: Space.s2),
          Card(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: Space.s1),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final (i, (label, value)) in lines.indexed)
                    Container(
                      padding: const EdgeInsets.symmetric(vertical: Space.s3),
                      decoration: i == lines.length - 1 && action == null
                          ? null
                          : const BoxDecoration(
                              border: Border(bottom: BorderSide(color: Palette.line)),
                            ),
                      child: Row(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          SizedBox(width: 88, child: Text(label, style: theme.textTheme.bodySmall)),
                          Expanded(child: SelectableText(value == null || value.isEmpty ? '—' : value)),
                        ],
                      ),
                    ),
                  if (action != null)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: Space.s2),
                      child: action,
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

class _Difference extends StatelessWidget {
  const _Difference(this.d);
  final Difference d;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    String show(String v) => v.trim().isEmpty ? '(empty)' : v;
    return Card(
      margin: const EdgeInsets.only(bottom: Space.s3),
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(d.label, style: theme.textTheme.titleMedium),
            const SizedBox(height: Space.s2),
            _Version(tag: 'Now', text: show(d.current), color: Palette.muted, background: Palette.surfaceAlt, strike: true),
            const SizedBox(height: Space.s2),
            _Version(tag: 'New', text: show(d.proposed), color: Palette.leaf900, background: Palette.leaf050),
          ],
        ),
      ),
    );
  }
}

class _Version extends StatelessWidget {
  const _Version({required this.tag, required this.text, required this.color, required this.background, this.strike = false});
  final String tag;
  final String text;
  final Color color;
  final Color background;
  final bool strike;

  @override
  Widget build(BuildContext context) => Container(
    width: double.infinity,
    padding: const EdgeInsets.all(Space.s3),
    decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(10)),
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Text(
          tag.toUpperCase(),
          style: TextStyle(fontSize: 11, fontWeight: FontWeight.w700, letterSpacing: 0.6, color: color),
        ),
        const SizedBox(height: 2),
        Text(
          text,
          style: TextStyle(
            color: color,
            decoration: strike ? TextDecoration.lineThrough : null,
            decorationColor: color.withValues(alpha: 0.6),
          ),
        ),
      ],
    ),
  );
}

// The permit: a photo is shown right here; a PDF opens in the phone's viewer.
// Either way it's downloaded with the admin's token (it's never public).
class _Document extends StatefulWidget {
  const _Document({required this.verificationId, required this.isPdf});
  final int verificationId;
  final bool isPdf;

  @override
  State<_Document> createState() => _DocumentState();
}

class _DocumentState extends State<_Document> {
  File? _file;
  bool _loading = false;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    if (!widget.isPdf) _download();
  }

  Future<File?> _download() async {
    if (_file != null) return _file;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final api = context.read<AppState>().api;
      final bytes = await api.download('${api.baseUrl}/admin/approvals/owners/${widget.verificationId}/document');
      final dir = await getTemporaryDirectory();
      final file = File('${dir.path}/permit-${widget.verificationId}.${widget.isPdf ? 'pdf' : 'img'}');
      await file.writeAsBytes(bytes, flush: true);
      if (mounted) setState(() => _file = file);
      return file;
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e);
      return null;
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  Future<void> _open() async {
    final file = await _download();
    if (file == null || !mounted) return;
    final result = await OpenFilex.open(file.path, type: widget.isPdf ? 'application/pdf' : 'image/*');
    if (result.type != ResultType.done && mounted) {
      showMessage(context, widget.isPdf ? 'No app on this phone can open PDFs.' : 'Couldn\'t open the photo.');
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_error != null) {
      return Notice(
        tone: NoticeTone.danger,
        icon: Icons.error_outline,
        text: _error!.message,
        action: TextButton(onPressed: _download, child: const Text('Try again')),
      );
    }
    if (widget.isPdf) {
      return OutlinedButton.icon(
        onPressed: _loading ? null : _open,
        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(56)),
        icon: _loading
            ? const SizedBox(width: 18, height: 18, child: CircularProgressIndicator(strokeWidth: 2))
            : const Icon(Icons.picture_as_pdf_outlined),
        label: const Text('Open the PDF'),
      );
    }
    if (_file == null) {
      return Container(
        height: 200,
        decoration: BoxDecoration(color: Palette.surfaceAlt, borderRadius: BorderRadius.circular(12)),
        child: const Center(child: CircularProgressIndicator()),
      );
    }
    return Semantics(
      button: true,
      label: 'Permit photo. Tap to zoom.',
      child: GestureDetector(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(
            fullscreenDialog: true,
            builder: (_) => Scaffold(
              backgroundColor: Colors.black,
              appBar: AppBar(backgroundColor: Colors.black, foregroundColor: Colors.white, title: const Text('Permit')),
              body: InteractiveViewer(maxScale: 5, child: Center(child: Image.file(_file!))),
            ),
          ),
        ),
        child: ClipRRect(
          borderRadius: BorderRadius.circular(12),
          child: Image.file(_file!, fit: BoxFit.cover, width: double.infinity),
        ),
      ),
    );
  }
}
