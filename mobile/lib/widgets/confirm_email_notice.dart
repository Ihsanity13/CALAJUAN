import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api/api_client.dart';
import '../state/app_state.dart';
import '../theme.dart';
import 'common.dart';

// "CONFIRM YOUR EMAIL": shown to visitors who haven't opened the link yet.
// Until they do, saving places and writing reviews are refused (403).
// Nothing is shown once the email is confirmed.
class ConfirmEmailNotice extends StatefulWidget {
  const ConfirmEmailNotice({super.key});

  @override
  State<ConfirmEmailNotice> createState() => _ConfirmEmailNoticeState();
}

class _ConfirmEmailNoticeState extends State<ConfirmEmailNotice> {
  bool _sending = false;
  bool _checking = false;

  Future<void> _resend() async {
    setState(() => _sending = true);
    try {
      final message = await context.read<AppState>().resendConfirmation();
      if (mounted) showMessage(context, message);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _sending = false);
    }
  }

  // After opening the link (in the browser), ask the server again
  Future<void> _check() async {
    setState(() => _checking = true);
    try {
      final state = context.read<AppState>();
      await state.refreshUser();
      if (mounted && state.user?.emailVerified == false) {
        showMessage(context, 'Not confirmed yet. Open the link in the newest email from Calajuan.');
      }
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _checking = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AppState>().user;
    if (user == null || !user.isVisitor || user.emailVerified) return const SizedBox.shrink();

    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s5),
      child: Notice(
        title: 'Confirm your email',
        text: 'We sent a link to ${user.email}. Open it to save places and write reviews. '
            'Not there? Look in Spam or Promotions.',
        icon: Icons.mark_email_unread_outlined,
        tone: NoticeTone.warning,
        action: Wrap(
          spacing: Space.s2,
          runSpacing: Space.s2,
          children: [
            OutlinedButton(
              onPressed: _sending ? null : _resend,
              child: Text(_sending ? 'Sending…' : 'Send it again'),
            ),
            TextButton(
              onPressed: _checking ? null : _check,
              child: Text(_checking ? 'Checking…' : 'I\'ve confirmed it'),
            ),
          ],
        ),
      ),
    );
  }
}
