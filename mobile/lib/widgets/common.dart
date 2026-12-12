import 'package:material_ui/material_ui.dart';
import 'package:url_launcher/url_launcher.dart';

import '../api/api_client.dart';
import '../theme.dart';

// SMALL PIECES SHARED BY EVERY SCREEN: loading and error states, empty states,
// messages, confirmations and number formatting.

// Loads something once, shows a spinner meanwhile and an error with "Try again".
// Pull down to refresh. builder gets the data and a function to reload it.
class Loader<T> extends StatefulWidget {
  const Loader({super.key, required this.load, required this.builder, this.scrollable = true, this.frame});

  final Future<T> Function() load;
  final Widget Function(BuildContext context, T data, Future<void> Function() reload) builder;
  // true: the error state can be pulled down to retry
  final bool scrollable;
  // Wraps the spinner and the error, e.g. in a Scaffold with an app bar (a way back)
  final Widget Function(Widget child)? frame;

  @override
  State<Loader<T>> createState() => LoaderState<T>();
}

class LoaderState<T> extends State<Loader<T>> {
  T? _data;
  ApiException? _error;
  bool _loading = true;

  @override
  void initState() {
    super.initState();
    reload();
  }

  Future<void> reload() async {
    setState(() {
      _loading = _data == null;
      _error = null;
    });
    try {
      final data = await widget.load();
      if (mounted) setState(() => _data = data);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final frame = widget.frame ?? (child) => child;
    if (_loading && _data == null) return frame(const LoadingView());
    if (_error != null && _data == null) {
      return frame(ErrorView(message: _error!.message, onRetry: reload, scrollable: widget.scrollable));
    }
    return widget.builder(context, _data as T, reload);
  }
}

// A whole screen's frame while it loads: an app bar with the title (and the back button)
Widget Function(Widget) pageFrame(String title) =>
    (child) => Scaffold(
      appBar: AppBar(title: Text(title, overflow: TextOverflow.ellipsis)),
      body: child,
    );

// In place of a part of the screen that couldn't be drawn (main.dart)
class BrokenPart extends StatelessWidget {
  const BrokenPart({super.key});

  @override
  Widget build(BuildContext context) => Directionality(
    textDirection: TextDirection.ltr,
    child: Container(
      color: Palette.surfaceAlt,
      padding: const EdgeInsets.all(Space.s4),
      alignment: Alignment.center,
      child: Text(
        'This part couldn\'t be shown. Go back and open it again.',
        textAlign: TextAlign.center,
        style: TextStyle(color: Palette.muted, fontSize: 14, decoration: TextDecoration.none),
      ),
    ),
  );
}

class LoadingView extends StatelessWidget {
  const LoadingView({super.key});

  @override
  Widget build(BuildContext context) => const Center(
    child: Padding(padding: EdgeInsets.all(Space.s6), child: CircularProgressIndicator()),
  );
}

class ErrorView extends StatelessWidget {
  const ErrorView({super.key, required this.message, this.onRetry, this.scrollable = true});
  final String message;
  final VoidCallback? onRetry;
  final bool scrollable;

  @override
  Widget build(BuildContext context) {
    final body = EmptyState(
      icon: Icons.cloud_off_outlined,
      title: 'Couldn\'t load this',
      text: message,
      action: onRetry == null ? null : OutlinedButton(onPressed: onRetry, child: const Text('Try again')),
    );
    if (!scrollable) return body;
    return RefreshIndicator(
      onRefresh: () async => onRetry?.call(),
      child: ListView(children: [const SizedBox(height: 80), body]),
    );
  }
}

// "No saved places yet": an icon, a title, a line of help and maybe a button
class EmptyState extends StatelessWidget {
  const EmptyState({super.key, required this.icon, required this.title, this.text, this.action});
  final IconData icon;
  final String title;
  final String? text;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: Space.s6, vertical: Space.s5),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Container(
            width: 64,
            height: 64,
            decoration: BoxDecoration(color: Palette.leaf050, shape: BoxShape.circle),
            child: Icon(icon, color: Palette.leaf700, size: 30),
          ),
          const SizedBox(height: Space.s4),
          Text(title, style: theme.textTheme.titleLarge, textAlign: TextAlign.center),
          if (text != null) ...[
            const SizedBox(height: Space.s2),
            Text(
              text!,
              style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
              textAlign: TextAlign.center,
            ),
          ],
          if (action != null) ...[const SizedBox(height: Space.s5), action!],
        ],
      ),
    );
  }
}

// A section heading with an optional link on the right ("See all")
class SectionTitle extends StatelessWidget {
  const SectionTitle(this.title, {super.key, this.subtitle, this.trailing});
  final String title;
  final String? subtitle;
  final Widget? trailing;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s3),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.end,
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(title, style: theme.textTheme.headlineSmall),
                if (subtitle != null) ...[const SizedBox(height: 2), Text(subtitle!, style: theme.textTheme.bodySmall)],
              ],
            ),
          ),
          ?trailing,
        ],
      ),
    );
  }
}

// A short note with an icon, in a soft box: hints, warnings, rejection reasons
class Notice extends StatelessWidget {
  const Notice({super.key, required this.text, this.title, this.icon = Icons.info_outline, this.tone = NoticeTone.info, this.action});
  final String text;
  final String? title;
  final IconData icon;
  final NoticeTone tone;
  final Widget? action;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = switch (tone) {
      NoticeTone.info => (Palette.surfaceAlt, Palette.ink),
      NoticeTone.success => (Palette.leaf050, Palette.leaf900),
      NoticeTone.warning => (Palette.warn050, Palette.skinText),
      NoticeTone.danger => (Palette.danger050, Palette.danger),
    };
    return Container(
      padding: const EdgeInsets.all(Space.s4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(12)),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Icon(icon, size: 20, color: fg),
          const SizedBox(width: Space.s3),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                if (title != null)
                  Text(
                    title!,
                    style: TextStyle(fontWeight: FontWeight.w700, color: fg),
                  ),
                if (title != null) const SizedBox(height: 2),
                Text(text, style: TextStyle(color: tone == NoticeTone.info ? Palette.ink : fg, height: 1.45)),
                if (action != null) ...[const SizedBox(height: Space.s3), action!],
              ],
            ),
          ),
        ],
      ),
    );
  }
}

enum NoticeTone { info, success, warning, danger }

// "Pending" / "Live" / "Not approved" tag for owners and admins
class StatusBadge extends StatelessWidget {
  const StatusBadge(this.status, {super.key});
  final String? status;

  @override
  Widget build(BuildContext context) {
    final (label, bg, fg, icon) = switch (status) {
      'approved' => ('Live', Palette.leaf050, Palette.leaf900, Icons.check_circle_outline),
      'pending' => ('Waiting for approval', Palette.warn050, Palette.skinText, Icons.schedule),
      'rejected' => ('Not approved', Palette.danger050, Palette.danger, Icons.error_outline),
      'draft' => ('Not sent yet', Palette.surfaceAlt, Palette.muted, Icons.edit_note),
      _ => (status ?? '', Palette.surfaceAlt, Palette.muted, Icons.circle_outlined),
    };
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 14, color: fg),
          const SizedBox(width: 4),
          Text(
            label,
            style: TextStyle(color: fg, fontSize: 12.5, fontWeight: FontWeight.w700),
          ),
        ],
      ),
    );
  }
}

// Opens a link, map or phone number in another app; says so when nothing on the phone can
Future<void> openLink(BuildContext context, String url, {String failed = 'Couldn\'t open that on this phone.'}) async {
  var opened = false;
  try {
    opened = await launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
  } catch (_) {}
  if (!opened && context.mounted) showMessage(context, failed);
}

void showMessage(BuildContext context, String message) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text(message)));
}

Future<bool> confirm(
  BuildContext context, {
  required String title,
  required String message,
  required String confirmLabel,
  bool danger = false,
}) async {
  final result = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title, style: Theme.of(context).textTheme.titleLarge),
      content: Text(message),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(
          style: danger ? FilledButton.styleFrom(backgroundColor: Palette.danger) : null,
          onPressed: () => Navigator.pop(context, true),
          child: Text(confirmLabel),
        ),
      ],
    ),
  );
  return result ?? false;
}

// Asks for a reason (admin rejections). null = cancelled.
Future<String?> askReason(BuildContext context, {required String title, required String hint}) {
  final controller = TextEditingController();
  final formKey = GlobalKey<FormState>();
  return showDialog<String>(
    context: context,
    builder: (context) => AlertDialog(
      title: Text(title, style: Theme.of(context).textTheme.titleLarge),
      content: Form(
        key: formKey,
        child: TextFormField(
          controller: controller,
          autofocus: true,
          maxLines: 4,
          maxLength: 1000,
          decoration: InputDecoration(hintText: hint),
          validator: (v) => (v == null || v.trim().isEmpty) ? 'Tell the owner why, so they know what to fix.' : null,
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
        FilledButton(
          style: FilledButton.styleFrom(backgroundColor: Palette.danger),
          onPressed: () {
            if (formKey.currentState!.validate()) Navigator.pop(context, controller.text.trim());
          },
          child: const Text('Reject'),
        ),
      ],
    ),
  );
}

// ---- Formatting (the same words as the website) ----

// 347 => "350 m", 6420 => "6.4 km"
String formatDistance(num meters) {
  if (meters < 1000) return '${(meters / 10).round().clamp(1, 99) * 10} m';
  return '${(meters / 1000).toStringAsFixed(meters < 100000 ? 1 : 0)} km';
}

// 840 => "14 min", 3900 => "1 hr 5 min"
String formatDuration(int seconds) {
  final minutes = (seconds / 60).round().clamp(1, 1 << 30);
  if (minutes < 60) return '$minutes min';
  final rest = minutes % 60;
  return '${minutes ~/ 60} hr${rest > 0 ? ' $rest min' : ''}';
}

// 1.24 => "1.2 km away", 0.3 => "300 m away"
String formatAway(double km) => '${formatDistance(km * 1000)} away';

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

// "Dec 5, 2026"
String formatDate(DateTime? date) => date == null ? '' : '${_months[date.month - 1]} ${date.day}, ${date.year}';

// "3:42 PM"
String formatTime(DateTime time) {
  final hour = time.hour % 12 == 0 ? 12 : time.hour % 12;
  return '$hour:${time.minute.toString().padLeft(2, '0')} ${time.hour < 12 ? 'AM' : 'PM'}';
}
