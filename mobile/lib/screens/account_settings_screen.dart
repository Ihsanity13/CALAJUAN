import 'package:image_picker/image_picker.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../api/models.dart';
import '../state/app_state.dart';
import '../theme.dart';
import '../widgets/avatar.dart';
import '../widgets/common.dart';

// ACCOUNT SETTINGS, for every role (the website's /account): profile photo,
// name and email, password. Visitors can also delete their account.
// Each part saves on its own, so a mistake in one never loses the others.
class AccountSettingsScreen extends StatelessWidget {
  const AccountSettingsScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AppState>().user;
    if (user == null) return const SizedBox.shrink();

    return Scaffold(
      appBar: AppBar(title: const Text('Account settings')),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, Space.s6),
          children: [
            _PhotoSection(user: user),
            const SizedBox(height: Space.s4),
            _DetailsSection(user: user),
            const SizedBox(height: Space.s4),
            const _PasswordSection(),
            const SizedBox(height: Space.s4),
            if (user.isVisitor)
              const _DeleteSection()
            else
              Notice(
                title: 'Closing your account',
                text:
                    '${user.isOwner ? 'Your account is linked to your places.' : 'Admin accounts are managed by the team.'} '
                    'To close it, contact the Calajuan team.',
              ),
          ],
        ),
      ),
    );
  }
}

// A titled card around one part of the settings
class _Section extends StatelessWidget {
  const _Section({required this.title, this.subtitle, required this.child, this.titleColor});
  final String title;
  final String? subtitle;
  final Widget child;
  final Color? titleColor;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            Text(title, style: theme.textTheme.titleLarge?.copyWith(color: titleColor)),
            if (subtitle != null) ...[const SizedBox(height: Space.s1), Text(subtitle!, style: theme.textTheme.bodySmall)],
            const SizedBox(height: Space.s4),
            child,
          ],
        ),
      ),
    );
  }
}

Widget _busyLabel(bool busy, String label, {Color color = Colors.white}) =>
    busy ? SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: color)) : Text(label);

// ---- PROFILE PHOTO ----

class _PhotoSection extends StatefulWidget {
  const _PhotoSection({required this.user});
  final User user;

  @override
  State<_PhotoSection> createState() => _PhotoSectionState();
}

class _PhotoSectionState extends State<_PhotoSection> {
  bool _busy = false;

  Future<void> _change() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            ListTile(
              leading: const Icon(Icons.photo_camera_outlined),
              title: const Text('Take a photo'),
              onTap: () => Navigator.pop(context, ImageSource.camera),
            ),
            ListTile(
              leading: const Icon(Icons.photo_library_outlined),
              title: const Text('Choose from your photos'),
              onTap: () => Navigator.pop(context, ImageSource.gallery),
            ),
            const SizedBox(height: Space.s2),
          ],
        ),
      ),
    );
    if (source == null || !mounted) return;

    final XFile? picked;
    try {
      picked = await ImagePicker().pickImage(
        source: source,
        maxWidth: 1024,
        maxHeight: 1024,
        imageQuality: 85,
        preferredCameraDevice: CameraDevice.front,
      );
    } catch (_) {
      if (mounted) showMessage(context, 'Couldn\'t open the ${source == ImageSource.camera ? 'camera' : 'photos'}.');
      return;
    }
    if (picked == null || !mounted) return;

    await _send((api) => api.multipart('/me/photo', fields: const {}, files: [UploadFile('photo', picked!.path)]));
  }

  Future<void> _remove() async {
    if (!await confirm(
      context,
      title: 'Remove your photo?',
      message: 'Your initials will show instead.',
      confirmLabel: 'Remove',
      danger: true,
    )) {
      return;
    }
    if (mounted) await _send((api) => api.delete('/me/photo'));
  }

  Future<void> _send(Future<Json> Function(ApiClient api) request) async {
    final state = context.read<AppState>();
    setState(() => _busy = true);
    try {
      final body = await request(state.api);
      state.updateUser(User.fromJson(Json.from(body['data'])));
      state.reviewsChanged(); // the photo shows on their reviews too
      if (mounted) showMessage(context, body['message'] ?? 'Saved.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.field('photo') ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.user;
    final hasPhoto = user.avatarUrl != null;
    return _Section(
      title: 'Profile photo',
      subtitle: 'Shown on your profile and next to your reviews.',
      child: Row(
        children: [
          Stack(
            alignment: Alignment.center,
            children: [
              UserAvatar(name: user.name, url: user.avatarUrl, size: 80),
              if (_busy)
                Container(
                  width: 80,
                  height: 80,
                  decoration: const BoxDecoration(color: Colors.black45, shape: BoxShape.circle),
                  child: const Padding(
                    padding: EdgeInsets.all(26),
                    child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white),
                  ),
                ),
            ],
          ),
          const SizedBox(width: Space.s4),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                FilledButton.icon(
                  onPressed: _busy ? null : _change,
                  icon: const Icon(Icons.photo_camera_outlined, size: 20),
                  label: Text(hasPhoto ? 'Change photo' : 'Add a photo'),
                ),
                if (hasPhoto)
                  TextButton.icon(
                    onPressed: _busy ? null : _remove,
                    style: TextButton.styleFrom(foregroundColor: Palette.danger),
                    icon: const Icon(Icons.delete_outline, size: 20),
                    label: const Text('Remove photo'),
                  ),
              ],
            ),
          ),
        ],
      ),
    );
  }
}

// ---- NAME AND EMAIL ----

class _DetailsSection extends StatefulWidget {
  const _DetailsSection({required this.user});
  final User user;

  @override
  State<_DetailsSection> createState() => _DetailsSectionState();
}

class _DetailsSectionState extends State<_DetailsSection> {
  final _form = GlobalKey<FormState>();
  late final _name = TextEditingController(text: widget.user.name);
  late final _email = TextEditingController(text: widget.user.email);
  bool _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    _name.dispose();
    _email.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    final state = context.read<AppState>();
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = await state.api.put('/me', {'name': _name.text.trim(), 'email': _email.text.trim()});
      state.updateUser(User.fromJson(Json.from(body['data'])));
      if (mounted) showMessage(context, body['message'] ?? 'Saved.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return _Section(
      title: 'Name and email',
      child: Form(
        key: _form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              Notice(text: _error!.message, icon: Icons.error_outline, tone: NoticeTone.danger),
              const SizedBox(height: Space.s4),
            ],
            TextFormField(
              controller: _name,
              textCapitalization: TextCapitalization.words,
              autofillHints: const [AutofillHints.name],
              decoration: InputDecoration(labelText: 'Name', errorText: _error?.field('name')),
              validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter your name.' : null,
            ),
            const SizedBox(height: Space.s4),
            TextFormField(
              controller: _email,
              keyboardType: TextInputType.emailAddress,
              autofillHints: const [AutofillHints.email],
              decoration: InputDecoration(labelText: 'Email', helperText: 'You log in with this email.', errorText: _error?.field('email')),
              validator: (v) => (v == null || !v.contains('@')) ? 'Enter a valid email address.' : null,
            ),
            const SizedBox(height: Space.s5),
            FilledButton(onPressed: _busy ? null : _save, child: _busyLabel(_busy, 'Save')),
          ],
        ),
      ),
    );
  }
}

// ---- PASSWORD ----

class _PasswordSection extends StatefulWidget {
  const _PasswordSection();

  @override
  State<_PasswordSection> createState() => _PasswordSectionState();
}

class _PasswordSectionState extends State<_PasswordSection> {
  final _form = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    _current.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    final api = context.read<AppState>().api;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = await api.put('/me/password', {
        'current_password': _current.text,
        'password': _password.text,
        'password_confirmation': _confirm.text,
      });
      _form.currentState!.reset();
      for (final c in [_current, _password, _confirm]) {
        c.clear();
      }
      if (mounted) showMessage(context, body['message'] ?? 'Your password is changed.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return _Section(
      title: 'Password',
      subtitle: 'You stay logged in on this phone. Other phones and the website will ask for the new password.',
      child: Form(
        key: _form,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              Notice(text: _error!.message, icon: Icons.error_outline, tone: NoticeTone.danger),
              const SizedBox(height: Space.s4),
            ],
            TextFormField(
              controller: _current,
              obscureText: true,
              autofillHints: const [AutofillHints.password],
              decoration: InputDecoration(labelText: 'Current password', errorText: _error?.field('current_password')),
              validator: (v) => (v == null || v.isEmpty) ? 'Enter your current password.' : null,
            ),
            const SizedBox(height: Space.s4),
            TextFormField(
              controller: _password,
              obscureText: true,
              autofillHints: const [AutofillHints.newPassword],
              decoration: InputDecoration(
                labelText: 'New password',
                helperText: 'At least 8 characters.',
                errorText: _error?.field('password'),
              ),
              validator: (v) => (v == null || v.length < 8) ? 'Use at least 8 characters.' : null,
            ),
            const SizedBox(height: Space.s4),
            TextFormField(
              controller: _confirm,
              obscureText: true,
              decoration: const InputDecoration(labelText: 'New password again'),
              validator: (v) => v != _password.text ? 'The passwords don\'t match.' : null,
            ),
            const SizedBox(height: Space.s5),
            FilledButton.icon(
              onPressed: _busy ? null : _save,
              icon: _busy ? const SizedBox.shrink() : const Icon(Icons.lock_outline, size: 20),
              label: _busyLabel(_busy, 'Change password'),
            ),
          ],
        ),
      ),
    );
  }
}

// ---- DELETE MY ACCOUNT (visitors) ----

class _DeleteSection extends StatelessWidget {
  const _DeleteSection();

  Future<void> _start(BuildContext context) async {
    final deleted = await showDialog<bool>(context: context, builder: (_) => const _DeleteDialog());
    if (deleted != true || !context.mounted) return;

    final state = context.read<AppState>();
    final messenger = ScaffoldMessenger.of(context);
    Navigator.of(context).popUntil((route) => route.isFirst);
    await state.forgetDeletedAccount();
    messenger.showSnackBar(const SnackBar(content: Text('Your account is deleted. Thanks for using Calajuan.')));
  }

  @override
  Widget build(BuildContext context) {
    return _Section(
      title: 'Delete my account',
      titleColor: Palette.danger,
      subtitle: 'This removes your account for good, with your reviews, saved places, notes and preferences. It can\'t be undone.',
      child: Align(
        alignment: Alignment.centerLeft,
        child: OutlinedButton.icon(
          onPressed: () => _start(context),
          style: OutlinedButton.styleFrom(
            foregroundColor: Palette.danger,
            side: BorderSide(color: Palette.danger),
          ),
          icon: const Icon(Icons.delete_outline, size: 20),
          label: const Text('Delete my account'),
        ),
      ),
    );
  }
}

class _DeleteDialog extends StatefulWidget {
  const _DeleteDialog();

  @override
  State<_DeleteDialog> createState() => _DeleteDialogState();
}

class _DeleteDialogState extends State<_DeleteDialog> {
  final _password = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    _password.dispose();
    super.dispose();
  }

  Future<void> _delete() async {
    if (_password.text.isEmpty) {
      setState(() => _error = 'Type your password to confirm.');
      return;
    }
    final api = context.read<AppState>().api;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await api.delete('/me', {'password': _password.text});
      if (mounted) Navigator.pop(context, true);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e.field('password') ?? e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: Text('Delete your account?', style: Theme.of(context).textTheme.titleLarge),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          const Text('Your reviews, saved places, notes and preferences go with it.'),
          const SizedBox(height: Space.s4),
          TextField(
            controller: _password,
            obscureText: true,
            autofocus: true,
            autofillHints: const [AutofillHints.password],
            decoration: InputDecoration(labelText: 'Your password', errorText: _error),
            onSubmitted: (_) => _delete(),
          ),
        ],
      ),
      actions: [
        TextButton(onPressed: _busy ? null : () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: Palette.dangerFill),
          onPressed: _busy ? null : _delete,
          child: _busyLabel(_busy, 'Delete for good'),
        ),
      ],
    );
  }
}
