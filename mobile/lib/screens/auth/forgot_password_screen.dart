import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

// FORGOT PASSWORD: the server emails a link. It opens the website's
// "Choose a new password" page (works 60 minutes); then they log in here again.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key, this.email = ''});

  // What they had typed on the log-in screen, so they don't type it twice
  final String email;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final _form = GlobalKey<FormState>();
  late final _email = TextEditingController(text: widget.email);
  bool _busy = false;
  String? _sent; // the server's answer, once the link is on its way
  ApiException? _error;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final message = await context.read<AppState>().forgotPassword(_email.text.trim());
      if (mounted) setState(() => _sent = message);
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
    return Scaffold(
      appBar: AppBar(title: const Text('Forgot password')),
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(Space.s5),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Form(
                key: _form,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    Text('Forgot your password?', style: theme.textTheme.headlineMedium),
                    const SizedBox(height: Space.s1),
                    Text(
                      'Enter the email you signed up with. We\'ll send you a link to choose a new one.',
                      style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
                    ),
                    const SizedBox(height: Space.s5),
                    if (_sent != null) ...[
                      Notice(
                        title: 'Check your email',
                        text: '$_sent Open it on this phone or a computer, then log in here with the new password.',
                        icon: Icons.mark_email_read_outlined,
                        tone: NoticeTone.success,
                      ),
                      const SizedBox(height: Space.s5),
                    ],
                    if (_error != null && _error!.fieldErrors.isEmpty) ...[
                      Notice(text: _error!.message, icon: Icons.error_outline, tone: NoticeTone.danger),
                      const SizedBox(height: Space.s4),
                    ],
                    TextFormField(
                      controller: _email,
                      keyboardType: TextInputType.emailAddress,
                      autofillHints: const [AutofillHints.email],
                      textInputAction: TextInputAction.send,
                      autofocus: widget.email.isEmpty,
                      onFieldSubmitted: (_) => _submit(),
                      decoration: InputDecoration(labelText: 'Email', errorText: _error?.field('email')),
                      validator: (v) => (v == null || !v.contains('@')) ? 'Enter the email you signed up with.' : null,
                    ),
                    const SizedBox(height: Space.s5),
                    FilledButton(
                      onPressed: _busy ? null : _submit,
                      child: _busy
                          ? const SizedBox(
                              width: 22,
                              height: 22,
                              child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white),
                            )
                          : Text(_sent == null ? 'Send me a link' : 'Send the link again'),
                    ),
                    const SizedBox(height: Space.s3),
                    TextButton(
                      onPressed: () => Navigator.of(context).pop(),
                      child: const Text('Back to log in'),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
