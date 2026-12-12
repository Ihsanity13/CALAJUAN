import 'dart:async';

import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/place_bits.dart';
import '../place/place_screen.dart';

// EXPLORE: every live place, with search, place types, and filters
// (experiences, budget, sort), like the website's /places. More load as you scroll.
class ExploreScreen extends StatefulWidget {
  const ExploreScreen({super.key});

  @override
  State<ExploreScreen> createState() => _ExploreScreenState();
}

class _Filters {
  String q = '';
  int? type;
  Set<int> interests = {};
  int? budget;
  String sort = 'name';

  int get panelCount => interests.length + (budget != null ? 1 : 0) + (sort != 'name' ? 1 : 0);

  Map<String, dynamic> query(int page) => {
    if (q.isNotEmpty) 'q': q,
    'type': type,
    'interests': interests.toList(),
    'budget': budget,
    if (sort != 'name') 'sort': sort,
    'page': page,
  };
}

class _ExploreScreenState extends State<ExploreScreen> {
  final _filters = _Filters();
  final _search = TextEditingController();
  final _scroll = ScrollController();
  Timer? _debounce;

  final List<Place> _places = [];
  int _page = 0;
  int _lastPage = 1;
  int _total = 0;
  bool _loading = false;
  ApiException? _error;
  int _request = 0; // only the newest search's answer is shown

  @override
  void initState() {
    super.initState();
    context.read<AppState>().loadCatalog();
    _scroll.addListener(() {
      if (_scroll.position.pixels > _scroll.position.maxScrollExtent - 600) _loadMore();
    });
    _reload();
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _search.dispose();
    _scroll.dispose();
    super.dispose();
  }

  Future<void> _reload() async {
    _page = 0;
    _lastPage = 1;
    await _loadMore(fresh: true);
  }

  Future<void> _loadMore({bool fresh = false}) async {
    if (!fresh && (_loading || _page >= _lastPage)) return;
    final ticket = ++_request;
    setState(() {
      _loading = true;
      _error = null;
    });
    try {
      final body = await context.read<AppState>().api.get('/places', query: _filters.query(_page + 1));
      if (ticket != _request || !mounted) return;
      final page = Paged.fromJson(body, Place.fromJson);
      setState(() {
        if (fresh) _places.clear();
        _places.addAll(page.items);
        _page = page.page;
        _lastPage = page.lastPage;
        _total = page.total;
      });
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (ticket == _request && mounted) setState(() => _error = e);
    } finally {
      if (ticket == _request && mounted) setState(() => _loading = false);
    }
  }

  void _onSearchChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      _filters.q = value.trim();
      _reload();
    });
  }

  Future<void> _openFilters() async {
    final state = context.read<AppState>();
    final changed = await showModalBottomSheet<bool>(
      context: context,
      isScrollControlled: true,
      builder: (_) => _FilterSheet(filters: _filters, interests: state.interests, options: state.options),
    );
    if (changed == true) _reload();
  }

  void _clearAll() {
    _search.clear();
    setState(() {
      _filters
        ..q = ''
        ..type = null
        ..interests = {}
        ..budget = null
        ..sort = 'name';
    });
    _reload();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final state = context.watch<AppState>();
    final anyFilter = _filters.q.isNotEmpty || _filters.type != null || _filters.panelCount > 0;

    return SafeArea(
      bottom: false,
      child: RefreshIndicator(
        onRefresh: _reload,
        child: CustomScrollView(
          controller: _scroll,
          slivers: [
            SliverPadding(
              padding: const EdgeInsets.fromLTRB(Space.s4, Space.s4, Space.s4, 0),
              sliver: SliverToBoxAdapter(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text('Explore Calauan', style: theme.textTheme.headlineMedium),
                    const SizedBox(height: Space.s4),
                    Row(
                      children: [
                        Expanded(
                          child: TextField(
                            controller: _search,
                            onChanged: _onSearchChanged,
                            textInputAction: TextInputAction.search,
                            decoration: InputDecoration(
                              hintText: 'Search places',
                              prefixIcon: const Icon(Icons.search),
                              suffixIcon: _search.text.isEmpty
                                  ? null
                                  : IconButton(
                                      tooltip: 'Clear search',
                                      icon: const Icon(Icons.close),
                                      onPressed: () {
                                        _search.clear();
                                        _onSearchChanged('');
                                        setState(() {});
                                      },
                                    ),
                            ),
                          ),
                        ),
                        const SizedBox(width: Space.s2),
                        Badge(
                          isLabelVisible: _filters.panelCount > 0,
                          label: Text('${_filters.panelCount}'),
                          backgroundColor: Palette.fruit700,
                          child: IconButton.outlined(
                            tooltip: 'Filters',
                            style: IconButton.styleFrom(
                              minimumSize: const Size(52, 52),
                              side: BorderSide(color: Palette.lineStrong),
                              backgroundColor: Palette.surface,
                            ),
                            icon: Icon(Icons.tune, color: Palette.leaf700),
                            onPressed: _openFilters,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
            ),
            // Place types as chips (one at a time)
            SliverToBoxAdapter(
              child: SizedBox(
                height: 60,
                child: ListView(
                  scrollDirection: Axis.horizontal,
                  padding: const EdgeInsets.symmetric(horizontal: Space.s4, vertical: Space.s3),
                  children: [_typeChip('All', null), for (final c in state.categories) _typeChip(c.name, c.id)],
                ),
              ),
            ),
            SliverPadding(
              padding: const EdgeInsets.symmetric(horizontal: Space.s4),
              sliver: SliverToBoxAdapter(
                child: Padding(
                  padding: const EdgeInsets.only(bottom: Space.s3),
                  child: Row(
                    children: [
                      Expanded(
                        child: Text(
                          _page == 0 && _loading ? 'Searching…' : '$_total ${_total == 1 ? 'place' : 'places'}',
                          style: theme.textTheme.bodySmall,
                          // Read out when the results change
                          semanticsLabel: '$_total ${_total == 1 ? 'place' : 'places'} found',
                        ),
                      ),
                      if (anyFilter) TextButton(onPressed: _clearAll, child: const Text('Clear all')),
                    ],
                  ),
                ),
              ),
            ),
            if (_error != null && _places.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: ErrorView(message: _error!.message, onRetry: _reload, scrollable: false),
              )
            else if (!_loading && _places.isEmpty)
              SliverFillRemaining(
                hasScrollBody: false,
                child: EmptyState(
                  icon: Icons.search_off,
                  title: 'No places match',
                  text: 'Try other words, or fewer filters.',
                  action: anyFilter ? OutlinedButton(onPressed: _clearAll, child: const Text('Clear all filters')) : null,
                ),
              )
            else
              SliverPadding(
                padding: const EdgeInsets.fromLTRB(Space.s4, 0, Space.s4, Space.s6),
                sliver: SliverList.separated(
                  itemCount: _places.length + (_page < _lastPage || _loading ? 1 : 0),
                  separatorBuilder: (_, _) => const SizedBox(height: Space.s4),
                  itemBuilder: (context, i) {
                    if (i >= _places.length) {
                      return _error != null
                          ? Center(
                              child: TextButton(onPressed: _loadMore, child: const Text('Couldn\'t load more. Try again')),
                            )
                          : const LoadingView();
                    }
                    final place = _places[i];
                    return PlaceCard(
                      place: place,
                      onTap: () => Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) => PlaceScreen(placeId: place.id, name: place.name),
                        ),
                      ),
                    );
                  },
                ),
              ),
          ],
        ),
      ),
    );
  }

  Widget _typeChip(String label, int? id) {
    final selected = _filters.type == id;
    return Padding(
      padding: const EdgeInsets.only(right: Space.s2),
      child: ChoiceChip(
        label: Text(label),
        selected: selected,
        showCheckmark: false,
        onSelected: (_) {
          setState(() => _filters.type = id);
          _reload();
        },
      ),
    );
  }
}

// THE FILTER SHEET: experiences (any of them), budget, sort. "Show places" applies.
class _FilterSheet extends StatefulWidget {
  const _FilterSheet({required this.filters, required this.interests, required this.options});
  final _Filters filters;
  final List<Interest> interests;
  final Options? options;

  @override
  State<_FilterSheet> createState() => _FilterSheetState();
}

class _FilterSheetState extends State<_FilterSheet> {
  late Set<int> _interests = {...widget.filters.interests};
  late int? _budget = widget.filters.budget;
  late String _sort = widget.filters.sort;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final budgets = widget.options?.budgets ?? [];
    final sorts = widget.options?.sorts ?? [Choice('name', 'Name (A to Z)'), Choice('rating', 'Highest rated')];

    return DraggableScrollableSheet(
      expand: false,
      initialChildSize: 0.75,
      maxChildSize: 0.95,
      builder: (context, scroll) => Column(
        children: [
          Expanded(
            child: ListView(
              controller: scroll,
              padding: const EdgeInsets.fromLTRB(Space.s5, 0, Space.s5, Space.s4),
              children: [
                Text('Filters', style: theme.textTheme.headlineSmall),
                const SizedBox(height: Space.s5),
                Text('Experiences', style: theme.textTheme.titleMedium),
                Text('Places with any of these', style: theme.textTheme.bodySmall),
                const SizedBox(height: Space.s3),
                Wrap(
                  spacing: Space.s2,
                  runSpacing: Space.s2,
                  children: [
                    for (final i in widget.interests)
                      FilterChip(
                        label: Text(i.name),
                        selected: _interests.contains(i.id),
                        onSelected: (on) => setState(() => on ? _interests.add(i.id) : _interests.remove(i.id)),
                      ),
                  ],
                ),
                const SizedBox(height: Space.s5),
                Text('Budget', style: theme.textTheme.titleMedium),
                const SizedBox(height: Space.s2),
                RadioGroup<int?>(
                  groupValue: _budget,
                  onChanged: (v) => setState(() => _budget = v),
                  child: Column(
                    children: [
                      const RadioListTile<int?>(value: null, title: Text('Any price'), contentPadding: EdgeInsets.zero),
                      for (final b in budgets)
                        RadioListTile<int?>(
                          value: int.parse(b.value),
                          title: Text(b.label),
                          subtitle: b.hint == null ? null : Text(b.hint!),
                          contentPadding: EdgeInsets.zero,
                        ),
                    ],
                  ),
                ),
                const SizedBox(height: Space.s4),
                Text('Sort by', style: theme.textTheme.titleMedium),
                const SizedBox(height: Space.s2),
                RadioGroup<String>(
                  groupValue: _sort,
                  onChanged: (v) => setState(() => _sort = v ?? 'name'),
                  child: Column(
                    children: [
                      for (final s in sorts) RadioListTile<String>(value: s.value, title: Text(s.label), contentPadding: EdgeInsets.zero),
                    ],
                  ),
                ),
              ],
            ),
          ),
          SafeArea(
            top: false,
            child: Container(
              padding: const EdgeInsets.fromLTRB(Space.s5, Space.s3, Space.s5, Space.s3),
              decoration: BoxDecoration(
                border: Border(top: BorderSide(color: Palette.line)),
              ),
              child: Row(
                children: [
                  TextButton(
                    onPressed: () => setState(() {
                      _interests = {};
                      _budget = null;
                      _sort = 'name';
                    }),
                    child: const Text('Reset'),
                  ),
                  const Spacer(),
                  FilledButton(
                    onPressed: () {
                      widget.filters
                        ..interests = _interests
                        ..budget = _budget
                        ..sort = _sort;
                      Navigator.pop(context, true);
                    },
                    child: const Text('Show places'),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
