import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

// What is being decided: the approval queue's three kinds
enum Waiting {
  owner('owners', 'business'),
  place('places', 'place'),
  change('changes', 'changes');

  const Waiting(this.path, this.noun);
  final String path;
  final String noun;
}

// APPROVE OR REJECT, at the bottom of every approval screen.
// Approving asks for a yes; rejecting asks for the reason the owner will read.
// Pops the screen with true once decided.
class DecisionBar extends StatefulWidget {
  const DecisionBar({super.key, required this.kind, required this.id, required this.name});
  final Waiting kind;
  final int id;
  final String name;

  @override
  State<DecisionBar> createState() => _DecisionBarState();
}

class _DecisionBarState extends State<DecisionBar> {
  bool _busy = false;

  Future<void> _decide(bool approve) async {
    final name = widget.name;
    String? reason;
    if (approve) {
      final (title, message) = switch (widget.kind) {
        Waiting.owner => ('Verify $name?', 'The owner can then add places. Check the permit first.'),
        Waiting.place => ('Approve $name?', 'It goes live and everyone can find it.'),
        Waiting.change => ('Approve these changes?', 'The live page of $name is updated right away.'),
      };
      if (!await confirm(context, title: title, message: message, confirmLabel: widget.kind == Waiting.owner ? 'Verify' : 'Approve')) {
        return;
      }
    } else {
      reason = await askReason(
        context,
        title: switch (widget.kind) {
          Waiting.owner => 'Don\'t verify $name',
          Waiting.place => 'Reject $name',
          Waiting.change => 'Reject these changes',
        },
        hint: 'What should the owner fix? They\'ll see this.',
      );
      if (reason == null) return;
    }
    if (!mounted) return;

    final state = context.read<AppState>();
    setState(() => _busy = true);
    try {
      final path = '/admin/approvals/${widget.kind.path}/${widget.id}/${approve ? 'approve' : 'reject'}';
      final body = await state.api.post(path, approve ? null : {'reason': reason});
      state.placesChanged();
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Done.');
      Navigator.pop(context, true);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (!mounted) return;
      // 404: someone else already decided it
      showMessage(context, e.status == 404 ? 'This was already decided by someone else.' : e.message);
      if (e.status == 404) {
        state.placesChanged();
        Navigator.pop(context, true);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Material(
      color: Palette.surface,
      elevation: 8,
      child: SafeArea(
        top: false,
        child: Padding(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s3, Space.s4, Space.s3),
          child: Row(
            children: [
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _busy ? null : () => _decide(false),
                  style: OutlinedButton.styleFrom(
                    foregroundColor: Palette.danger,
                    side: BorderSide(color: Palette.danger),
                  ),
                  icon: const Icon(Icons.close),
                  label: const Text('Reject'),
                ),
              ),
              const SizedBox(width: Space.s3),
              Expanded(
                child: FilledButton.icon(
                  onPressed: _busy ? null : () => _decide(true),
                  icon: const Icon(Icons.check),
                  label: Text(widget.kind == Waiting.owner ? 'Verify' : 'Approve'),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
