import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

// SIGN UP as a visitor, or as a business owner (who then verifies their business).
// The same rules as the website's sign-up; the server's messages show under each field.
class RegisterScreen extends StatefulWidget {
  const RegisterScreen({super.key});

  @override
  State<RegisterScreen> createState() => _RegisterScreenState();
}

class _RegisterScreenState extends State<RegisterScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  final _businessName = TextEditingController();
  final _businessPhone = TextEditingController();

  bool _owner = false;
  int? _categoryId;
  bool _busy = false;
  ApiException? _error;

  @override
  void initState() {
    super.initState();
    context.read<AppState>().loadCatalog();
  }

  @override
  void dispose() {
    for (final c in [_name, _email, _password, _confirm, _businessName, _businessPhone]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<AppState>().register({
        'name': _name.text.trim(),
        'email': _email.text.trim(),
        'password': _password.text,
        'password_confirmation': _confirm.text,
        'account_type': _owner ? 'owner' : 'visitor',
        if (_owner) ...{
          'business_name': _businessName.text.trim(),
          'category_id': _categoryId,
          'business_phone': _businessPhone.text.trim(),
        },
      });
      // Logged in: close this screen; the app shows the right tabs underneath
      if (mounted) Navigator.of(context).popUntil((route) => route.isFirst);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final categories = context.watch<AppState>().categories;

    return Scaffold(
      appBar: AppBar(title: const Text('Create an account')),
      body: SafeArea(
        child: Form(
          key: _form,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s5, Space.s2, Space.s5, Space.s6),
            children: [
              Text('I\'m joining as', style: theme.textTheme.titleMedium),
              const SizedBox(height: Space.s2),
              SegmentedButton<bool>(
                segments: const [
                  ButtonSegment(value: false, label: Text('Visitor'), icon: Icon(Icons.hiking)),
                  ButtonSegment(value: true, label: Text('Business owner'), icon: Icon(Icons.storefront_outlined)),
                ],
                selected: {_owner},
                showSelectedIcon: false,
                onSelectionChanged: (v) => setState(() => _owner = v.first),
              ),
              const SizedBox(height: Space.s2),
              Text(
                _owner
                    ? 'List your place in Calauan. We check every business before its places go live.'
                    : 'Find places to visit in Calauan, save favorites and share reviews.',
                style: theme.textTheme.bodySmall,
              ),
              const SizedBox(height: Space.s5),
              if (_error != null && _error!.fieldErrors.isEmpty) ...[
                Notice(text: _error!.message, icon: Icons.error_outline, tone: NoticeTone.danger),
                const SizedBox(height: Space.s4),
              ],
              TextFormField(
                controller: _name,
                textCapitalization: TextCapitalization.words,
                autofillHints: const [AutofillHints.name],
                decoration: InputDecoration(labelText: 'Your name', errorText: _error?.field('name')),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter your name.' : null,
              ),
              const SizedBox(height: Space.s4),
              TextFormField(
                controller: _email,
                keyboardType: TextInputType.emailAddress,
                autofillHints: const [AutofillHints.email],
                decoration: InputDecoration(labelText: 'Email', errorText: _error?.field('email')),
                validator: (v) => (v == null || !v.contains('@')) ? 'Enter a valid email address.' : null,
              ),
              const SizedBox(height: Space.s4),
              TextFormField(
                controller: _password,
                obscureText: true,
                autofillHints: const [AutofillHints.newPassword],
                decoration: InputDecoration(
                  labelText: 'Password',
                  helperText: 'At least 8 characters.',
                  errorText: _error?.field('password'),
                ),
                validator: (v) => (v == null || v.length < 8) ? 'Use at least 8 characters.' : null,
              ),
              const SizedBox(height: Space.s4),
              TextFormField(
                controller: _confirm,
                obscureText: true,
                decoration: const InputDecoration(labelText: 'Confirm password'),
                validator: (v) => v != _password.text ? 'The passwords don\'t match.' : null,
              ),
              if (_owner) ...[
                const SizedBox(height: Space.s6),
                Text('Your business', style: theme.textTheme.titleLarge),
                const SizedBox(height: Space.s1),
                Text('Just the basics for now. You\'ll send your permit details next.', style: theme.textTheme.bodySmall),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _businessName,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(labelText: 'Business name', errorText: _error?.field('business_name')),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter the business name.' : null,
                ),
                const SizedBox(height: Space.s4),
                DropdownButtonFormField<int>(
                  initialValue: _categoryId,
                  decoration: InputDecoration(labelText: 'Type of business', errorText: _error?.field('category_id')),
                  items: [for (final c in categories) DropdownMenuItem(value: c.id, child: Text(c.name))],
                  onChanged: (v) => setState(() => _categoryId = v),
                  validator: (v) => v == null ? 'Choose the type of business.' : null,
                ),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _businessPhone,
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(labelText: 'Business phone', errorText: _error?.field('business_phone')),
                  validator: (v) => (v == null || v.trim().isEmpty) ? 'Enter a phone number for the business.' : null,
                ),
              ],
              const SizedBox(height: Space.s6),
              FilledButton(
                onPressed: _busy ? null : _submit,
                child: _busy
                    ? const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white))
                    : Text(_owner ? 'Create business account' : 'Create account'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
