import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import 'forgot_password_screen.dart';
import 'register_screen.dart';
import '../../widgets/pineapple_switch.dart';

// LOG IN: the first screen for anyone without an account on this phone.
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _showPassword = false;
  ApiException? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await context.read<AppState>().login(_email.text.trim(), _password.text);
      // RootGate swaps to the right tabs by itself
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
      body: SafeArea(
        child: Stack(
          children: [
            Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(Space.s5),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: AutofillGroup(
                    child: Form(
                      key: _form,
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.stretch,
                        children: [
                          Center(child: Image.asset('assets/images/logo.png', height: 72, semanticLabel: 'Calajuan')),
                          const SizedBox(height: Space.s6),
                          Text('Welcome back', style: theme.textTheme.headlineMedium),
                          const SizedBox(height: Space.s1),
                          Text('Log in to find where to go in Calauan.', style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted)),
                          const SizedBox(height: Space.s5),
                          if (_error != null && _error!.fieldErrors.isEmpty) ...[
                            Notice(text: _error!.message, icon: Icons.error_outline, tone: NoticeTone.danger),
                            const SizedBox(height: Space.s4),
                          ],
                          TextFormField(
                            controller: _email,
                            keyboardType: TextInputType.emailAddress,
                            autofillHints: const [AutofillHints.email],
                            textInputAction: TextInputAction.next,
                            decoration: InputDecoration(labelText: 'Email', errorText: _error?.field('email')),
                            validator: (v) => (v == null || !v.contains('@')) ? 'Enter your email address.' : null,
                          ),
                          const SizedBox(height: Space.s4),
                          TextFormField(
                            controller: _password,
                            obscureText: !_showPassword,
                            autofillHints: const [AutofillHints.password],
                            textInputAction: TextInputAction.done,
                            onFieldSubmitted: (_) => _submit(),
                            decoration: InputDecoration(
                              labelText: 'Password',
                              suffixIcon: IconButton(
                                tooltip: _showPassword ? 'Hide password' : 'Show password',
                                icon: Icon(_showPassword ? Icons.visibility_off_outlined : Icons.visibility_outlined),
                                onPressed: () => setState(() => _showPassword = !_showPassword),
                              ),
                            ),
                            validator: (v) => (v == null || v.isEmpty) ? 'Enter your password.' : null,
                          ),
                          Align(
                            alignment: Alignment.centerRight,
                            child: TextButton(
                              onPressed: _busy
                                  ? null
                                  : () => Navigator.of(context).push(
                                      MaterialPageRoute(builder: (_) => ForgotPasswordScreen(email: _email.text.trim())),
                                    ),
                              child: const Text('Forgot password?'),
                            ),
                          ),
                          const SizedBox(height: Space.s2),
                          FilledButton(
                            onPressed: _busy ? null : _submit,
                            child: _busy
                                ? const SizedBox(
                                    width: 22,
                                    height: 22,
                                    child: CircularProgressIndicator(strokeWidth: 2.5, color: Colors.white),
                                  )
                                : const Text('Log in'),
                          ),
                          const SizedBox(height: Space.s4),
                          // Wraps onto two lines on small phones with large text
                          Wrap(
                            alignment: WrapAlignment.center,
                            crossAxisAlignment: WrapCrossAlignment.center,
                            children: [
                              Text('New to Calajuan?', style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted)),
                              TextButton(
                                onPressed: _busy
                                    ? null
                                    : () => Navigator.of(context).push(MaterialPageRoute(builder: (_) => const RegisterScreen())),
                                child: const Text('Create an account'),
                              ),
                            ],
                          ),
                        ],
                      ),
                    ),
                  ),
                ),
              ),
            ),
            // Light or dark, before logging in too
            const Positioned(top: Space.s1, right: Space.s2, child: PineappleSwitch()),
          ],
        ),
      ),
    );
  }
}
