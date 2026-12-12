import 'package:file_picker/file_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

// VERIFY YOUR BUSINESS: the form (first time, or after a "no"), or "We're checking"
// while the Calajuan team looks at it. Once approved, the owner's places take over.
class VerificationScreen extends StatefulWidget {
  const VerificationScreen({super.key});

  @override
  State<VerificationScreen> createState() => _VerificationScreenState();
}

class _VerificationScreenState extends State<VerificationScreen> {
  final _loader = GlobalKey<LoaderState<Verification?>>();

  Future<Verification?> _load() async {
    final state = context.read<AppState>();
    await state.ensureCatalog();
    final body = await state.api.get('/business/verification');
    final v = body['data'] is Map ? Verification.fromJson(Json.from(body['data'])) : null;
    // Approved since the last look: refresh the account, which switches to "My places"
    if (v?.status == 'approved') await state.refreshUser();
    return v;
  }

  Future<void> _reload() async => _loader.currentState?.reload();

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      bottom: false,
      child: Loader<Verification?>(
        key: _loader,
        load: _load,
        builder: (context, v, reload) {
          if (v != null && v.status == 'pending') return _Checking(v: v, onRefresh: reload);
          return _VerificationForm(existing: v, onSent: _reload);
        },
      ),
    );
  }
}

// "We're checking your business"
class _Checking extends StatelessWidget {
  const _Checking({required this.v, required this.onRefresh});
  final Verification v;
  final Future<void> Function() onRefresh;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return RefreshIndicator(
      onRefresh: onRefresh,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
        children: [
          Text('Verification', style: theme.textTheme.headlineMedium),
          const SizedBox(height: Space.s4),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(Space.s5),
              child: Column(
                children: [
                  Container(
                    width: 64,
                    height: 64,
                    decoration: BoxDecoration(color: Palette.warn050, shape: BoxShape.circle),
                    child: Icon(Icons.hourglass_top_rounded, color: Palette.skinText, size: 32),
                  ),
                  const SizedBox(height: Space.s4),
                  Text('We\'re checking your business', style: theme.textTheme.headlineSmall, textAlign: TextAlign.center),
                  const SizedBox(height: Space.s2),
                  Text(
                    'This usually takes 1 to 2 working days. We may call your business phone to confirm. '
                    'You can add places as soon as it\'s approved.',
                    style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
                    textAlign: TextAlign.center,
                  ),
                  const SizedBox(height: Space.s4),
                  OutlinedButton.icon(onPressed: onRefresh, icon: const Icon(Icons.refresh), label: const Text('Check again')),
                ],
              ),
            ),
          ),
          const SizedBox(height: Space.s5),
          SectionTitle('What you sent', subtitle: v.updatedAt != null ? 'On ${formatDate(v.updatedAt)}' : null),
          const SizedBox(height: Space.s2),
          Card(
            child: Padding(
              padding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: Space.s2),
              child: Column(
                children: [
                  _Line('Business', v.businessName),
                  _Line('Type', v.categoryName),
                  _Line('Address', v.businessAddress),
                  _Line('Phone', v.businessPhone),
                  _Line('Your role', v.applicantRoleLabel),
                  _Line('Registration', v.registrationTypeLabel),
                  _Line('Number', v.registrationNumber),
                  _Line('Document', v.hasDocument ? (v.documentIsPdf ? 'PDF uploaded' : 'Photo uploaded') : null, last: true),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line(this.label, this.value, {this.last = false});
  final String label;
  final String? value;
  final bool last;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      padding: const EdgeInsets.symmetric(vertical: Space.s3),
      decoration: last
          ? null
          : BoxDecoration(
              border: Border(bottom: BorderSide(color: Palette.line)),
            ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          SizedBox(width: 104, child: Text(label, style: theme.textTheme.bodySmall)),
          Expanded(child: Text(value == null || value!.isEmpty ? '—' : value!, style: theme.textTheme.bodyMedium)),
        ],
      ),
    );
  }
}

// The form: the business, the person, the registration and the document
class _VerificationForm extends StatefulWidget {
  const _VerificationForm({required this.existing, required this.onSent});
  final Verification? existing;
  final Future<void> Function() onSent;

  @override
  State<_VerificationForm> createState() => _VerificationFormState();
}

class _VerificationFormState extends State<_VerificationForm> {
  static const _maxBytes = 5 * 1024 * 1024;

  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.existing?.businessName ?? '');
  late final _phone = TextEditingController(text: widget.existing?.businessPhone ?? '');
  late final _address = TextEditingController(text: widget.existing?.businessAddress ?? '');
  late final _number = TextEditingController(text: widget.existing?.registrationNumber ?? '');
  late int? _categoryId = widget.existing?.categoryId;
  late String? _role = widget.existing?.applicantRole;
  late String? _registration = widget.existing?.registrationType;
  PlatformFile? _document;
  bool _confirmed = false;
  bool _tried = false;
  bool _busy = false;
  ApiException? _error;

  bool get _hasOldDocument => widget.existing?.hasDocument ?? false;

  @override
  void dispose() {
    for (final c in [_name, _phone, _address, _number]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _pickDocument() async {
    try {
      final file = await FilePicker.pickFile(type: FileType.custom, allowedExtensions: ['jpg', 'jpeg', 'png', 'webp', 'pdf']);
      if (file == null || file.path == null || !mounted) return;
      if ((file.lengthSync() ?? 0) > _maxBytes) {
        showMessage(context, 'That file is bigger than 5 MB. Take a smaller photo or scan.');
        return;
      }
      setState(() => _document = file);
    } catch (_) {
      if (mounted) showMessage(context, 'Couldn\'t open your files. Try again.');
    }
  }

  Future<void> _submit() async {
    setState(() => _tried = true);
    final ok = _form.currentState!.validate() && _categoryId != null && _role != null && _registration != null;
    final needsDocument = !_hasOldDocument && _document == null;
    if (!ok || needsDocument || !_confirmed) {
      showMessage(context, 'Some details are missing. Check the highlighted fields.');
      return;
    }
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = await context.read<AppState>().api.multipart(
        '/business/verification',
        fields: {
          'business_name': _name.text.trim(),
          'category_id': _categoryId,
          'business_phone': _phone.text.trim(),
          'business_address': _address.text.trim(),
          'applicant_role': _role,
          'registration_type': _registration,
          'registration_number': _number.text.trim(),
          'confirm_legit': true,
        },
        files: [if (_document != null) UploadFile('permit_document', _document!.path!)],
      );
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Sent.');
      await widget.onSent();
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (!mounted) return;
      setState(() => _error = e);
      showMessage(context, e.fieldErrors.isEmpty ? e.message : 'Some details need fixing. Check the highlighted fields.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  String? _required(String? v, String message) => (v == null || v.trim().isEmpty) ? message : null;

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final options = state.options!;
    final theme = Theme.of(context);
    final rejected = widget.existing?.status == 'rejected';
    final errorStyle = TextStyle(color: theme.colorScheme.error, fontSize: 12.5);

    return RefreshIndicator(
      onRefresh: widget.onSent, // reloads: the team may have answered
      child: Form(
        key: _form,
        autovalidateMode: _tried ? AutovalidateMode.onUserInteraction : AutovalidateMode.disabled,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, Space.s6),
          children: [
            Text('Verify your business', style: theme.textTheme.headlineMedium),
            const SizedBox(height: Space.s1),
            Text(
              'Before your places go live, the Calajuan team checks that the business is real. '
              'We usually check within 1 to 2 working days.',
              style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
            ),
            const SizedBox(height: Space.s4),
            if (rejected) ...[
              Notice(
                tone: NoticeTone.danger,
                icon: Icons.error_outline,
                title: 'Your business wasn\'t verified',
                text: '${widget.existing!.rejectionReason ?? ''}\n\nCorrect the details below and send them again.'.trim(),
              ),
              const SizedBox(height: Space.s4),
            ],
            _Card(
              title: 'Your business',
              children: [
                TextFormField(
                  controller: _name,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(labelText: 'Business name', errorText: _error?.field('business_name')),
                  validator: (v) => _required(v, 'Enter your business name.'),
                ),
                const SizedBox(height: Space.s4),
                DropdownButtonFormField<int>(
                  initialValue: state.categories.any((c) => c.id == _categoryId) ? _categoryId : null,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: 'Type of business',
                    errorText: _error?.field('category_id') ?? (_tried && _categoryId == null ? 'Choose the type of business.' : null),
                  ),
                  items: [for (final c in state.categories) DropdownMenuItem(value: c.id, child: Text(c.name))],
                  onChanged: (v) => setState(() => _categoryId = v),
                ),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _address,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(labelText: 'Business address', errorText: _error?.field('business_address')),
                  validator: (v) => _required(v, 'Enter the business address.'),
                ),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _phone,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(labelText: 'Business phone', errorText: _error?.field('business_phone')),
                  validator: (v) => _required(v, 'Enter a phone number we can call.'),
                ),
              ],
            ),
            _Card(
              title: 'You and your registration',
              children: [
                DropdownButtonFormField<String>(
                  initialValue: options.applicantRoles.any((c) => c.value == _role) ? _role : null,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: 'Your role in the business',
                    errorText: _error?.field('applicant_role') ?? (_tried && _role == null ? 'Choose your role in the business.' : null),
                  ),
                  items: [for (final c in options.applicantRoles) DropdownMenuItem(value: c.value, child: Text(c.label))],
                  onChanged: (v) => setState(() => _role = v),
                ),
                const SizedBox(height: Space.s4),
                DropdownButtonFormField<String>(
                  initialValue: options.registrationTypes.any((c) => c.value == _registration) ? _registration : null,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: 'Kind of registration',
                    errorText:
                        _error?.field('registration_type') ??
                        (_tried && _registration == null ? 'Choose the kind of registration you have.' : null),
                  ),
                  items: [
                    for (final c in options.registrationTypes)
                      DropdownMenuItem(
                        value: c.value,
                        child: Text(c.label, overflow: TextOverflow.ellipsis),
                      ),
                  ],
                  onChanged: (v) => setState(() => _registration = v),
                ),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _number,
                  decoration: InputDecoration(
                    labelText: 'Registration or permit number',
                    helperText: 'The number on the document you upload below.',
                    errorText: _error?.field('registration_number'),
                  ),
                  validator: (v) => _required(v, 'Enter the registration or permit number.'),
                ),
              ],
            ),
            _Card(
              title: 'Permit or certificate',
              subtitle: 'JPG, PNG, WebP or PDF, up to 5 MB. Only the Calajuan team can see it; it\'s never shown publicly.',
              children: [
                OutlinedButton.icon(
                  onPressed: _pickDocument,
                  style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(56), alignment: Alignment.centerLeft),
                  icon: Icon(
                    _document == null
                        ? Icons.upload_file
                        : (_document!.extension == 'pdf' ? Icons.picture_as_pdf_outlined : Icons.image_outlined),
                  ),
                  label: Text(
                    _document?.name ?? (_hasOldDocument ? 'Replace the document (optional)' : 'Choose a photo or PDF'),
                    overflow: TextOverflow.ellipsis,
                  ),
                ),
                if (_hasOldDocument && _document == null)
                  Padding(
                    padding: const EdgeInsets.only(top: Space.s2),
                    child: Text('We still have your last upload.', style: theme.textTheme.bodySmall),
                  ),
                if (_error?.field('permit_document') != null || (_tried && !_hasOldDocument && _document == null))
                  Padding(
                    padding: const EdgeInsets.only(top: Space.s2),
                    child: Text(
                      _error?.field('permit_document') ?? 'Upload a photo or scan of your permit or certificate.',
                      style: errorStyle,
                    ),
                  ),
              ],
            ),
            CheckboxListTile(
              value: _confirmed,
              onChanged: (v) => setState(() => _confirmed = v ?? false),
              controlAffinity: ListTileControlAffinity.leading,
              contentPadding: EdgeInsets.zero,
              title: const Text('I am the owner or an authorized representative of this business, and the information above is true.'),
              subtitle: Text(
                _tried && !_confirmed ? 'Please confirm that the information is true.' : 'Accounts with false information are removed.',
                style: _tried && !_confirmed ? errorStyle : null,
              ),
            ),
            const SizedBox(height: Space.s3),
            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              Notice(text: _error!.message, tone: NoticeTone.danger, icon: Icons.error_outline),
              const SizedBox(height: Space.s3),
            ],
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(_busy ? 'Sending…' : (rejected ? 'Send again' : 'Send for verification')),
            ),
          ],
        ),
      ),
    );
  }
}

class _Card extends StatelessWidget {
  const _Card({required this.title, this.subtitle, required this.children});
  final String title;
  final String? subtitle;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s4),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(Space.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(title, style: theme.textTheme.titleLarge),
              if (subtitle != null) ...[const SizedBox(height: 2), Text(subtitle!, style: theme.textTheme.bodySmall)],
              const SizedBox(height: Space.s4),
              ...children,
            ],
          ),
        ),
      ),
    );
  }
}
