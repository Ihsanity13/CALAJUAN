import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';

// Place types ("Restaurant", "Resort") or interests ("Food", "Nature")
enum CatalogKind {
  types('/admin/categories', 'Place types', 'place type'),
  interests('/admin/interests', 'Interests', 'interest');

  const CatalogKind(this.path, this.title, this.noun);
  final String path;
  final String title;
  final String noun;
}

class _Item {
  _Item(Json j) : id = j['id'], name = j['name'] ?? '', color = j['color'], places = (j['places_count'] as num?)?.toInt() ?? 0;
  final int id;
  final String name;
  final String? color;
  final int places;
}

// PLACE TYPES / INTERESTS: add, rename, recolor, delete.
class CatalogScreen extends StatefulWidget {
  const CatalogScreen({super.key, required this.kind});
  final CatalogKind kind;

  @override
  State<CatalogScreen> createState() => _CatalogScreenState();
}

class _CatalogScreenState extends State<CatalogScreen> {
  final _loader = GlobalKey<LoaderState<List<_Item>>>();

  CatalogKind get kind => widget.kind;

  Future<void> _changed() async {
    await _loader.currentState?.reload();
    if (!mounted) return;
    final state = context.read<AppState>();
    await state.loadCatalog(force: true); // the forms' lists
    state.placesChanged();
  }

  Future<void> _edit([_Item? item]) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => _EditDialog(kind: kind, item: item),
    );
    if (saved == true) await _changed();
  }

  Future<void> _delete(_Item item) async {
    final message = kind == CatalogKind.types
        ? 'Only types that no place uses can be deleted.'
        : item.places > 0
        ? '${item.places} ${item.places == 1 ? 'place loses' : 'places lose'} this interest. Visitors who picked it keep their other interests.'
        : 'No place uses it.';
    if (!await confirm(context, title: 'Delete "${item.name}"?', message: message, confirmLabel: 'Delete', danger: true)) return;
    if (!mounted) return;
    try {
      final body = await context.read<AppState>().api.delete('${kind.path}/${item.id}');
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Deleted.');
      await _changed();
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    }
  }

  @override
  Widget build(BuildContext context) {
    final api = context.read<AppState>().api;
    final theme = Theme.of(context);
    return Scaffold(
      appBar: AppBar(title: Text(kind.title)),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _edit(),
        icon: const Icon(Icons.add),
        label: Text('Add ${kind.noun}'),
      ),
      body: Loader<List<_Item>>(
        key: _loader,
        load: () async => ((await api.get(kind.path))['data'] as List).map((e) => _Item(Json.from(e))).toList(),
        builder: (context, items, reload) => RefreshIndicator(
          onRefresh: reload,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, 96),
            children: [
              Text(
                kind == CatalogKind.types
                    ? 'Every place has one type. Visitors filter the directory by type.'
                    : 'Places have any number of interests. Visitors pick theirs for recommendations.',
                style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted),
              ),
              const SizedBox(height: Space.s4),
              if (items.isEmpty)
                EmptyState(icon: Icons.sell_outlined, title: 'No ${kind.title.toLowerCase()} yet')
              else
                Card(
                  clipBehavior: Clip.antiAlias,
                  child: Column(
                    children: [
                      for (final (i, item) in items.indexed) ...[
                        if (i > 0) const Divider(height: 1),
                        ListTile(
                          onTap: () => _edit(item),
                          title: kind == CatalogKind.interests
                              ? Align(
                                  alignment: Alignment.centerLeft,
                                  child: InterestPill(Interest(id: item.id, name: item.name, color: item.color ?? 'gray')),
                                )
                              : Text(item.name, style: theme.textTheme.titleMedium),
                          subtitle: Text('${item.places} ${item.places == 1 ? 'place' : 'places'}'),
                          trailing: IconButton(
                            tooltip: 'Delete ${item.name}',
                            icon: const Icon(Icons.delete_outline),
                            onPressed: () => _delete(item),
                          ),
                        ),
                      ],
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _EditDialog extends StatefulWidget {
  const _EditDialog({required this.kind, this.item});
  final CatalogKind kind;
  final _Item? item;

  @override
  State<_EditDialog> createState() => _EditDialogState();
}

class _EditDialogState extends State<_EditDialog> {
  late final _name = TextEditingController(text: widget.item?.name ?? '');
  late String _color = widget.item?.color ?? 'green';
  bool _busy = false;
  ApiException? _error;

  @override
  void dispose() {
    _name.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    final api = context.read<AppState>().api;
    final data = {'name': _name.text.trim(), if (widget.kind == CatalogKind.interests) 'color': _color};
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = widget.item == null
          ? await api.post(widget.kind.path, data)
          : await api.put('${widget.kind.path}/${widget.item!.id}', data);
      if (!mounted) return;
      showMessage(context, body['message'] ?? 'Saved.');
      Navigator.pop(context, true);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) setState(() => _error = e);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final options = context.watch<AppState>().options;
    final isInterest = widget.kind == CatalogKind.interests;
    return AlertDialog(
      title: Text(
        widget.item == null ? 'Add ${widget.kind.noun}' : 'Edit ${widget.kind.noun}',
        style: Theme.of(context).textTheme.titleLarge,
      ),
      content: SingleChildScrollView(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            TextField(
              controller: _name,
              autofocus: widget.item == null,
              textCapitalization: TextCapitalization.words,
              decoration: InputDecoration(labelText: 'Name', errorText: _error?.field('name')),
              onChanged: (_) => setState(() {}), // live preview of the pill
              onSubmitted: (_) => _save(),
            ),
            if (isInterest && options != null) ...[
              const SizedBox(height: Space.s4),
              Text('Color', style: Theme.of(context).textTheme.titleSmall),
              const SizedBox(height: Space.s2),
              Wrap(
                spacing: Space.s2,
                runSpacing: Space.s2,
                children: [
                  for (final c in options.interestColors)
                    _Swatch(color: c.value, label: c.label, selected: _color == c.value, onTap: () => setState(() => _color = c.value)),
                ],
              ),
              const SizedBox(height: Space.s3),
              Text('Preview', style: Theme.of(context).textTheme.bodySmall),
              const SizedBox(height: Space.s1),
              InterestPill(Interest(id: 0, name: _name.text.trim().isEmpty ? 'Interest' : _name.text.trim(), color: _color)),
            ],
            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              const SizedBox(height: Space.s3),
              Text(_error!.message, style: TextStyle(color: Palette.danger)),
            ],
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
        FilledButton(onPressed: _busy ? null : _save, child: Text(_busy ? 'Saving…' : 'Save')),
      ],
    );
  }
}

class _Swatch extends StatelessWidget {
  const _Swatch({required this.color, required this.label, required this.selected, required this.onTap});
  final String color;
  final String label;
  final bool selected;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final (bg, fg) = Palette.interest[color] ?? Palette.interest['gray']!;
    return Semantics(
      button: true,
      selected: selected,
      label: label,
      child: Tooltip(
        message: label,
        child: InkWell(
          onTap: onTap,
          customBorder: const CircleBorder(),
          child: Container(
            width: 40,
            height: 40,
            decoration: BoxDecoration(
              color: bg,
              shape: BoxShape.circle,
              border: Border.all(color: selected ? Palette.ink : fg.withValues(alpha: 0.35), width: selected ? 2.5 : 1),
            ),
            child: selected ? Icon(Icons.check, size: 20, color: fg) : null,
          ),
        ),
      ),
    );
  }
}
