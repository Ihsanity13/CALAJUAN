import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../services/location.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';
import '../place/reviews_section.dart';

// SAVED: the visitor's trip list, in two lists (the website's /saved):
//   Want to go  - saved, not visited yet
//   Been there  - marked visited (and nudged to rate it)
// with search, a type filter, four sorts and a private note on each place.
// Reloads when a place is saved or un-saved anywhere in the app.
class SavedScreen extends StatefulWidget {
  const SavedScreen({super.key, required this.onExplore});
  final VoidCallback onExplore;

  @override
  State<SavedScreen> createState() => SavedScreenState();
}

class SavedScreenState extends State<SavedScreen> {
  SavedList _list = SavedList.want;
  SavedSort _sort = SavedSort.recent;
  int? _categoryId;
  String _query = '';
  (double, double)? _location;

  final _search = TextEditingController();
  Timer? _typing;

  SavedPage? _page;
  ApiException? _error;
  bool _loading = false;
  int _request = 0; // only the newest answer is shown
  int? _version;

  // The profile's numbers open a list directly
  void showList(SavedList list) {
    if (list == _list) return;
    setState(() => _list = list);
    _load();
  }

  @override
  void initState() {
    super.initState();
    // Location already allowed: show distances without asking
    Location.isAllowed().then((allowed) async {
      if (!allowed) return;
      try {
        _location = await Location.current();
        if (mounted) _load();
      } on LocationProblem {
        // Distances are a bonus here
      }
    });
  }

  @override
  void dispose() {
    _typing?.cancel();
    _search.dispose();
    super.dispose();
  }

  Future<void> _load() async {
    final request = ++_request;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final body = await context.read<AppState>().api.get(
        '/saved',
        query: {
          'list': _list.key,
          if (_query.isNotEmpty) 'q': _query,
          'category': _categoryId,
          'sort': _sort.key,
          'lat': _location?.$1,
          'lng': _location?.$2,
        },
      );
      if (!mounted || request != _request) return;
      setState(() => _page = SavedPage.fromJson(body));
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted && request == _request) setState(() => _error = e);
    } finally {
      if (mounted && request == _request) setState(() => _loading = false);
    }
  }

  void _onSearch(String text) {
    _typing?.cancel();
    _typing = Timer(const Duration(milliseconds: 350), () {
      if (text.trim() == _query) return;
      _query = text.trim();
      _load();
    });
  }

  void _clearFilters() {
    _search.clear();
    _query = '';
    _categoryId = null;
    _load();
  }

  Future<void> _pickSort(SavedSort sort) async {
    if (sort == SavedSort.distance && _location == null) {
      try {
        _location = await Location.current();
      } on LocationProblem catch (e) {
        if (!mounted) return;
        ScaffoldMessenger.of(context)
          ..hideCurrentSnackBar()
          ..showSnackBar(
            SnackBar(
              content: Text(e.canOpenSettings ? e.message : 'To sort by distance, allow Calajuan to use your location.'),
              action: e.canOpenSettings ? const SnackBarAction(label: 'Settings', onPressed: Location.openSettings) : null,
            ),
          );
        return;
      }
    }
    if (!mounted) return;
    setState(() => _sort = sort);
    _load();
  }

  // ---- Changing one saved place ----

  Future<void> _setVisited(SavedPlace saved, bool visited) async {
    final state = context.read<AppState>();
    final messenger = ScaffoldMessenger.of(context);
    try {
      await state.api.patch('/saved/${saved.place.id}', {'visited': visited});
      state.savedChanged();
      messenger
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            content: Text(visited ? 'Moved to Been there.' : 'Moved back to Want to go.'),
            // Just been there and never rated it: ask now, while it's fresh
            action: visited && !saved.reviewed
                ? SnackBarAction(label: 'Rate it', onPressed: () => _rate(saved))
                : SnackBarAction(label: 'Undo', onPressed: () => _setVisited(saved, !visited)),
          ),
        );
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    }
  }

  Future<void> _rate(SavedPlace saved) async {
    final rated = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => ReviewSheet(placeId: saved.place.id, placeName: saved.place.name),
    );
    if (rated == true && mounted) context.read<AppState>().savedChanged();
  }

  Future<void> _editNote(SavedPlace saved) async {
    final note = await showModalBottomSheet<String>(
      context: context,
      isScrollControlled: true,
      showDragHandle: true,
      builder: (_) => _NoteSheet(saved: saved),
    );
    if (note == null || !mounted) return;
    final state = context.read<AppState>();
    try {
      final body = await state.api.patch('/saved/${saved.place.id}', {'note': note.isEmpty ? null : note});
      state.savedChanged();
      if (mounted) showMessage(context, note.isEmpty ? 'Your note is deleted.' : body['message'] ?? 'Your note is saved.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.field('note') ?? e.message);
    }
  }

  Future<void> _remove(SavedPlace saved) async {
    if (!await confirm(
      context,
      title: 'Remove from saved?',
      message: saved.note == null ? '${saved.place.name} leaves your list.' : '${saved.place.name} leaves your list, with your note.',
      confirmLabel: 'Remove',
      danger: true,
    )) {
      return;
    }
    if (!mounted) return;
    final state = context.read<AppState>();
    try {
      await state.api.delete('/places/${saved.place.id}/save');
      state.savedChanged();
      if (mounted) showMessage(context, 'Removed from your saved places.');
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (mounted) showMessage(context, e.message);
    }
  }

  void _open(Place place) => Navigator.of(context).push(
    MaterialPageRoute(
      builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
    ),
  );

  // ---- Screen ----

  @override
  Widget build(BuildContext context) {
    // Saved, removed or changed anywhere: reload
    final version = context.watch<AppState>().savedVersion;
    if (version != _version) {
      _version = version;
      WidgetsBinding.instance.addPostFrameCallback((_) {
        if (mounted) _load();
      });
    }

    final page = _page;
    final theme = Theme.of(context);
    final nothingSaved = page != null && page.counts.values.every((n) => n == 0);
    final filtered = _query.isNotEmpty || _categoryId != null;

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: _load,
        child: CustomScrollView(
          slivers: [
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, 0),
              sliver: SliverList.list(
                children: [
                  Text('Saved places', style: theme.textTheme.headlineMedium),
                  const SizedBox(height: Space.s1),
                  Text('Your trip list. Notes are only for you.', style: theme.textTheme.bodySmall),
                  const SizedBox(height: Space.s4),
                  if (!nothingSaved) ...[
                    _ListSwitch(
                      selected: _list,
                      counts: page?.counts,
                      onChanged: (list) {
                        setState(() => _list = list);
                        _load();
                      },
                    ),
                    const SizedBox(height: Space.s3),
                    _Tools(
                      search: _search,
                      onSearch: _onSearch,
                      onClearSearch: () {
                        _search.clear();
                        _onSearch('');
                      },
                      sort: _sort,
                      onSort: _pickSort,
                      categories: page?.categories ?? const [],
                      categoryId: _categoryId,
                      onCategory: (id) {
                        setState(() => _categoryId = id);
                        _load();
                      },
                    ),
                  ],
                  SizedBox(height: 3, child: _loading && page != null ? const LinearProgressIndicator() : null),
                  const SizedBox(height: Space.s2),
                ],
              ),
            ),
            if (page == null && _error == null)
              const SliverFillRemaining(hasScrollBody: false, child: LoadingView())
            else if (page == null)
              SliverFillRemaining(
                hasScrollBody: false,
                child: ErrorView(message: _error!.message, onRetry: _load, scrollable: false),
              )
            else if (nothingSaved)
              SliverToBoxAdapter(
                child: EmptyState(
                  icon: Icons.favorite_border,
                  title: 'Nothing saved yet',
                  text: 'Tap Save on a place to keep it here. Mark it Been there after your visit.',
                  action: FilledButton(onPressed: widget.onExplore, child: const Text('Explore places')),
                ),
              )
            else if (page.places.isEmpty)
              SliverToBoxAdapter(
                child: filtered
                    ? EmptyState(
                        icon: Icons.search_off,
                        title: 'No saved places match',
                        text: 'Try another word or type.',
                        action: OutlinedButton(onPressed: _clearFilters, child: const Text('Clear filters')),
                      )
                    : _list == SavedList.want
                    ? const EmptyState(
                        icon: Icons.favorite_border,
                        title: 'Your Want to go list is empty',
                        text: 'Everything you saved is marked Been there. Save more places from Explore.',
                      )
                    : const EmptyState(
                        icon: Icons.flag_outlined,
                        title: 'No places marked yet',
                        text: 'After you visit a saved place, tap Been there on it. You\'ll find it here.',
                      ),
              )
            else ...[
              if (filtered)
                SliverPadding(
                  padding: const EdgeInsets.fromLTRB(Space.s4, 0, Space.s4, Space.s3),
                  sliver: SliverToBoxAdapter(
                    child: Row(
                      children: [
                        Expanded(
                          child: Text(
                            '${page.places.length} ${page.places.length == 1 ? 'place' : 'places'}',
                            style: theme.textTheme.titleSmall,
                          ),
                        ),
                        TextButton(onPressed: _clearFilters, child: const Text('Clear filters')),
                      ],
                    ),
                  ),
                ),
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(Space.s4, 0, Space.s4, Space.s6),
                sliver: SliverList.separated(
                  itemCount: page.places.length,
                  separatorBuilder: (_, _) => const SizedBox(height: Space.s4),
                  itemBuilder: (context, i) {
                    final saved = page.places[i];
                    return PlaceCard(
                      place: saved.place,
                      onTap: () => _open(saved.place),
                      extra: _SavedDetails(
                        saved: saved,
                        onVisited: () => _setVisited(saved, !saved.visited),
                        onRate: () => _rate(saved),
                        onNote: () => _editNote(saved),
                        onRemove: () => _remove(saved),
                      ),
                    );
                  },
                ),
              ),
            ],
          ],
        ),
      ),
    );
  }
}

// Want to go | Been there, with how many are in each
class _ListSwitch extends StatelessWidget {
  const _ListSwitch({required this.selected, required this.counts, required this.onChanged});
  final SavedList selected;
  final Map<SavedList, int>? counts;
  final ValueChanged<SavedList> onChanged;

  @override
  Widget build(BuildContext context) {
    return SizedBox(
      width: double.infinity,
      child: SegmentedButton<SavedList>(
        segments: [
          for (final list in SavedList.values)
            ButtonSegment(
              value: list,
              icon: Icon(list == SavedList.want ? Icons.favorite_border : Icons.flag_outlined, size: 18),
              label: Text(counts == null ? list.label : '${list.label} (${counts![list]})', maxLines: 1),
            ),
        ],
        selected: {selected},
        showSelectedIcon: false,
        onSelectionChanged: (v) => onChanged(v.first),
      ),
    );
  }
}

// Search, then the sort and the place types in one scrolling row
class _Tools extends StatelessWidget {
  const _Tools({
    required this.search,
    required this.onSearch,
    required this.onClearSearch,
    required this.sort,
    required this.onSort,
    required this.categories,
    required this.categoryId,
    required this.onCategory,
  });
  final TextEditingController search;
  final ValueChanged<String> onSearch;
  final VoidCallback onClearSearch;
  final SavedSort sort;
  final ValueChanged<SavedSort> onSort;
  final List<PlaceType> categories;
  final int? categoryId;
  final ValueChanged<int?> onCategory;

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ValueListenableBuilder(
          valueListenable: search,
          builder: (context, value, _) => TextField(
            controller: search,
            onChanged: onSearch,
            textInputAction: TextInputAction.search,
            decoration: InputDecoration(
              hintText: 'Search my saved places',
              prefixIcon: const Icon(Icons.search),
              suffixIcon: value.text.isEmpty ? null : IconButton(tooltip: 'Clear', icon: const Icon(Icons.close), onPressed: onClearSearch),
              isDense: true,
            ),
          ),
        ),
        const SizedBox(height: Space.s3),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          clipBehavior: Clip.none,
          child: Row(
            children: [
              PopupMenuButton<SavedSort>(
                tooltip: 'Sort',
                initialValue: sort,
                onSelected: onSort,
                itemBuilder: (_) => [
                  for (final s in SavedSort.values) CheckedPopupMenuItem(value: s, checked: s == sort, child: Text(s.label)),
                ],
                child: IgnorePointer(
                  child: Chip(
                    avatar: Icon(Icons.swap_vert, size: 18, color: Palette.leaf700),
                    label: Text(sort.label),
                    deleteIcon: const Icon(Icons.arrow_drop_down),
                    onDeleted: () {},
                  ),
                ),
              ),
              // Types only when there's a choice to make
              if (categories.length > 1) ...[
                const SizedBox(width: Space.s2),
                Container(width: 1, height: 24, color: Palette.line),
                const SizedBox(width: Space.s2),
                ChoiceChip(label: const Text('All types'), selected: categoryId == null, onSelected: (_) => onCategory(null)),
                for (final c in categories) ...[
                  const SizedBox(width: Space.s2),
                  ChoiceChip(label: Text(c.name), selected: categoryId == c.id, onSelected: (on) => onCategory(on ? c.id : null)),
                ],
              ],
            ],
          ),
        ),
      ],
    );
  }
}

// Under each card: when (and how far), the note, and what can be done
class _SavedDetails extends StatelessWidget {
  const _SavedDetails({required this.saved, required this.onVisited, required this.onRate, required this.onNote, required this.onRemove});
  final SavedPlace saved;
  final VoidCallback onVisited;
  final VoidCallback onRate;
  final VoidCallback onNote;
  final VoidCallback onRemove;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final small = theme.textTheme.bodySmall;
    final when = saved.visited ? 'Been there since ${formatDate(saved.visitedAt)}' : 'Saved ${formatDate(saved.savedAt)}';

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Divider(height: 1, color: Palette.line),
        const SizedBox(height: Space.s3),
        Row(
          children: [
            Icon(saved.visited ? Icons.flag_outlined : Icons.favorite_border, size: 16, color: Palette.leaf700),
            const SizedBox(width: Space.s1),
            Flexible(child: Text(saved.distanceKm == null ? when : '$when · ${formatAway(saved.distanceKm!)}', style: small)),
          ],
        ),
        if (saved.note != null) ...[
          const SizedBox(height: Space.s2),
          Material(
            color: Palette.warn050,
            borderRadius: BorderRadius.circular(8),
            child: InkWell(
              onTap: onNote,
              borderRadius: BorderRadius.circular(8),
              child: Padding(
                padding: const EdgeInsets.symmetric(horizontal: Space.s3, vertical: Space.s2),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Padding(
                      padding: const EdgeInsets.only(top: 2),
                      child: Icon(Icons.sticky_note_2_outlined, size: 16, color: Palette.skin),
                    ),
                    const SizedBox(width: Space.s2),
                    Expanded(
                      child: Text(saved.note!, style: theme.textTheme.bodyMedium, semanticsLabel: 'My note: ${saved.note}'),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
        const SizedBox(height: Space.s3),
        Wrap(
          spacing: Space.s2,
          runSpacing: Space.s2,
          children: [
            // Been there and not rated: the rating comes first
            if (saved.visited && !saved.reviewed)
              FilledButton.icon(
                onPressed: onRate,
                style: FilledButton.styleFrom(backgroundColor: Palette.fruit300, foregroundColor: Palette.onBright),
                icon: const Icon(Icons.star_outline_rounded, size: 20),
                label: const Text('Rate it'),
              ),
            OutlinedButton.icon(
              onPressed: onVisited,
              icon: Icon(saved.visited ? Icons.favorite_border : Icons.flag_outlined, size: 18),
              label: Text(saved.visited ? 'Move to Want to go' : 'Been there'),
            ),
          ],
        ),
        const SizedBox(height: Space.s1),
        Row(
          children: [
            TextButton.icon(
              onPressed: onNote,
              style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: Space.s2)),
              icon: const Icon(Icons.edit_note, size: 20),
              label: Text(saved.note == null ? 'Add a note' : 'Edit note'),
            ),
            const Spacer(),
            TextButton.icon(
              onPressed: onRemove,
              style: TextButton.styleFrom(
                foregroundColor: Palette.danger,
                padding: const EdgeInsets.symmetric(horizontal: Space.s2),
              ),
              icon: const Icon(Icons.delete_outline, size: 20),
              label: const Text('Remove'),
            ),
          ],
        ),
      ],
    );
  }
}

// Write or change the private note. Pops the new text ('' = delete it), or null.
class _NoteSheet extends StatefulWidget {
  const _NoteSheet({required this.saved});
  final SavedPlace saved;

  @override
  State<_NoteSheet> createState() => _NoteSheetState();
}

class _NoteSheetState extends State<_NoteSheet> {
  late final _note = TextEditingController(text: widget.saved.note ?? '');

  @override
  void dispose() {
    _note.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: EdgeInsets.fromLTRB(Space.s5, 0, Space.s5, MediaQuery.viewInsetsOf(context).bottom + Space.s5),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(widget.saved.note == null ? 'Add a note' : 'Edit your note', style: theme.textTheme.headlineSmall),
          const SizedBox(height: Space.s1),
          Text(widget.saved.place.name, style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted)),
          const SizedBox(height: Space.s4),
          TextField(
            controller: _note,
            autofocus: true,
            minLines: 3,
            maxLines: 6,
            maxLength: 500,
            textCapitalization: TextCapitalization.sentences,
            decoration: const InputDecoration(hintText: 'E.g. go on a weekday, try the tilapia', helperText: 'Only you can see this.'),
          ),
          const SizedBox(height: Space.s4),
          Row(
            children: [
              if (widget.saved.note != null)
                TextButton(
                  onPressed: () => Navigator.pop(context, ''),
                  style: TextButton.styleFrom(foregroundColor: Palette.danger),
                  child: const Text('Delete note'),
                ),
              const Spacer(),
              TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
              const SizedBox(width: Space.s2),
              FilledButton(onPressed: () => Navigator.pop(context, _note.text.trim()), child: const Text('Save note')),
            ],
          ),
        ],
      ),
    );
  }
}
