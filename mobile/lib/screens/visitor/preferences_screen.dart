import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';

// PREFERENCES: what the visitor enjoys (at least one), place types they like,
// their budget and how far they'd go. setup = right after signing up ("Skip for now").
class PreferencesScreen extends StatefulWidget {
  const PreferencesScreen({super.key, this.setup = false});
  final bool setup;

  @override
  State<PreferencesScreen> createState() => _PreferencesScreenState();
}

class _PreferencesScreenState extends State<PreferencesScreen> {
  Set<int> _interests = {};
  Set<int> _categories = {};
  int? _budget;
  int? _distance;
  bool _loaded = false;
  bool _saving = false;
  ApiException? _error;
  ApiException? _loadError;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    final state = context.read<AppState>();
    setState(() => _loadError = null);
    try {
      await state.ensureCatalog();
      final prefs = Preferences.fromJson(Json.from((await state.api.get('/preferences'))['data']));
      if (!mounted) return;
      setState(() {
        _interests = prefs.interests.map((i) => i.id).toSet();
        _categories = prefs.categories.map((c) => c.id).toSet();
        _budget = prefs.budget;
        _distance = prefs.distance;
        _loaded = true;
      });
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _loadError = e);
    }
  }

  Future<void> _save() async {
    if (_interests.isEmpty) {
      setState(
        () => _error = ApiException('Pick at least one thing you enjoy.', fieldErrors: {'interests': 'Pick at least one thing you enjoy.'}),
      );
      return;
    }
    final state = context.read<AppState>();
    setState(() {
      _saving = true;
      _error = null;
    });
    try {
      await state.api.put('/preferences', {
        'interests': _interests.toList(),
        'categories': _categories.toList(),
        'budget': _budget,
        'distance': _distance,
      });
      await state.refreshUser();
      state.preferencesChanged();
      if (!mounted) return;
      showMessage(
        context,
        widget.setup ? 'Preferences saved. You can change them anytime on your profile.' : 'Your preferences are updated.',
      );
      Navigator.pop(context);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final state = context.watch<AppState>();
    final options = state.options;

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.setup ? 'Welcome to Calajuan' : 'My preferences'),
        automaticallyImplyLeading: !widget.setup,
        actions: [if (widget.setup) TextButton(onPressed: () => Navigator.pop(context), child: const Text('Skip for now'))],
      ),
      body: _loadError != null
          ? ErrorView(message: _loadError!.message, onRetry: _load)
          : !_loaded
          ? const LoadingView()
          : ListView(
              padding: const EdgeInsets.fromLTRB(Space.s5, Space.s2, Space.s5, 120),
              children: [
                if (widget.setup) ...[
                  Text('What do you enjoy?', style: theme.textTheme.headlineMedium),
                  const SizedBox(height: Space.s1),
                  Text(
                    'We\'ll use this to suggest places for you. You can change it anytime.',
                    style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
                  ),
                  const SizedBox(height: Space.s5),
                ],
                _Heading('I enjoy', 'Pick at least one.', error: _error?.field('interests')),
                Wrap(
                  spacing: Space.s2,
                  runSpacing: Space.s2,
                  children: [
                    for (final i in state.interests)
                      FilterChip(
                        label: Text(i.name),
                        selected: _interests.contains(i.id),
                        onSelected: (on) => setState(() => on ? _interests.add(i.id) : _interests.remove(i.id)),
                      ),
                  ],
                ),
                const SizedBox(height: Space.s6),
                const _Heading('Place types I like', 'Optional. Leave empty for any type.'),
                Wrap(
                  spacing: Space.s2,
                  runSpacing: Space.s2,
                  children: [
                    for (final c in state.categories)
                      FilterChip(
                        label: Text(c.name),
                        selected: _categories.contains(c.id),
                        onSelected: (on) => setState(() => on ? _categories.add(c.id) : _categories.remove(c.id)),
                      ),
                  ],
                ),
                const SizedBox(height: Space.s6),
                const _Heading('My budget', null),
                RadioGroup<int?>(
                  groupValue: _budget,
                  onChanged: (v) => setState(() => _budget = v),
                  child: Column(
                    children: [
                      const RadioListTile<int?>(value: null, title: Text('Any price'), contentPadding: EdgeInsets.zero),
                      for (final b in options?.budgets ?? <Choice>[])
                        RadioListTile<int?>(
                          value: int.parse(b.value),
                          title: Text(b.label),
                          subtitle: b.hint == null ? null : Text(b.hint!),
                          contentPadding: EdgeInsets.zero,
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: Space.s5),
                const _Heading('How far I\'d go', 'Used when you share your location.'),
                RadioGroup<int?>(
                  groupValue: _distance,
                  onChanged: (v) => setState(() => _distance = v),
                  child: Column(
                    children: [
                      const RadioListTile<int?>(value: null, title: Text('Any distance'), contentPadding: EdgeInsets.zero),
                      for (final d in options?.distances ?? <Choice>[])
                        RadioListTile<int?>(
                          value: int.parse(d.value),
                          title: Text(d.label),
                          subtitle: d.hint == null ? null : Text(d.hint!),
                          contentPadding: EdgeInsets.zero,
                        ),
                    ],
                  ),
                ),
              ],
            ),
      bottomNavigationBar: !_loaded
          ? null
          : SafeArea(
              child: Container(
                padding: const EdgeInsets.fromLTRB(Space.s5, Space.s3, Space.s5, Space.s3),
                decoration: BoxDecoration(
                  color: Palette.page,
                  border: Border(top: BorderSide(color: Palette.line)),
                ),
                child: FilledButton(onPressed: _saving ? null : _save, child: Text(_saving ? 'Saving…' : 'Save preferences')),
              ),
            ),
    );
  }
}

class _Heading extends StatelessWidget {
  const _Heading(this.title, this.hint, {this.error});
  final String title;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s3),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(title, style: theme.textTheme.titleLarge),
          if (hint != null) Text(hint!, style: theme.textTheme.bodySmall),
          if (error != null)
            Padding(
              padding: const EdgeInsets.only(top: 4),
              child: Text(
                error!,
                style: TextStyle(color: Palette.danger, fontWeight: FontWeight.w600),
              ),
            ),
        ],
      ),
    );
  }
}
