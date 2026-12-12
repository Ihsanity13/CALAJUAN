import 'dart:io';

import 'package:flutter_map/flutter_map.dart';
import 'package:image_picker/image_picker.dart';
import 'package:latlong2/latlong.dart';
import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../../api/api_client.dart';
import '../../api/models.dart';
import '../../state/app_state.dart';
import '../../theme.dart';
import '../../widgets/common.dart';
import '../../widgets/map_bits.dart';
import 'location_picker_screen.dart';
import '../../validators.dart';

// Who is filling in the form: the rules differ a little.
// Owners: new places and changes wait for the Calajuan team. Admins: live right away, plus labels.
enum FormRole { owner, admin }

const maxPhotos = 10; // the same limit as the website

// ADD OR EDIT A PLACE: the website's place form, one section per card.
// Pops with true when saved.
class PlaceFormScreen extends StatefulWidget {
  const PlaceFormScreen({super.key, required this.role, this.place, this.change});
  final FormRole role;
  final Place? place; // editing (in full); null = a new place
  final PlaceChange? change; // an owner's change still waiting: the form starts from it

  @override
  State<PlaceFormScreen> createState() => _PlaceFormScreenState();
}

class _Day {
  _Day(this.open, this.opens, this.closes);
  bool open;
  TimeOfDay opens;
  TimeOfDay closes;
}

class _PlaceFormScreenState extends State<PlaceFormScreen> {
  final _form = GlobalKey<FormState>();
  final _name = TextEditingController();
  final _description = TextEditingController();
  final _address = TextEditingController();
  final _priceNote = TextEditingController();
  final _phone = TextEditingController();
  final _email = TextEditingController();
  final _website = TextEditingController();
  final _facebook = TextEditingController();

  int? _categoryId;
  final Set<int> _interests = {};
  int? _priceLevel;
  LatLng? _spot;
  final Map<int, _Day> _hours = {
    for (var d = 0; d < 7; d++) d: _Day(false, const TimeOfDay(hour: 8, minute: 0), const TimeOfDay(hour: 17, minute: 0)),
  };
  bool _featured = false, _hot = false, _new = false;
  final List<XFile> _photos = [];

  bool _busy = false;
  bool _tried = false; // show "required" hints only after the first try
  ApiException? _error;

  bool get _editing => widget.place != null;
  bool get _isAdmin => widget.role == FormRole.admin;

  int get _photosAlready => (widget.place?.images.length ?? 0) + (widget.change?.images.length ?? 0);
  int get _photosLeft => maxPhotos - _photosAlready - _photos.length;

  @override
  void initState() {
    super.initState();
    _fill();
  }

  // Start from the place, with the owner's waiting change on top
  void _fill() {
    final p = widget.place;
    final f = widget.change?.fields ?? const <String, dynamic>{};
    String text(String key, String? current) => f.containsKey(key) ? (f[key]?.toString() ?? '') : (current ?? '');

    _name.text = text('name', p?.name);
    _description.text = text('description', p?.description);
    _address.text = text('address', p?.address);
    _priceNote.text = text('price_note', p?.priceNote);
    _phone.text = text('phone', p?.phone);
    _email.text = text('email', p?.email);
    _website.text = text('website', p?.website);
    _facebook.text = text('facebook', p?.facebook);
    _categoryId = int.tryParse(text('category_id', p?.category?.id.toString()));
    _priceLevel = int.tryParse(text('price_level', p?.price?.level.toString()));

    final lat = double.tryParse(text('latitude', p?.latitude.toString()));
    final lng = double.tryParse(text('longitude', p?.longitude.toString()));
    if (lat != null && lng != null && (lat != 0 || lng != 0)) _spot = LatLng(lat, lng);

    if (widget.change != null) {
      _interests.addAll(widget.change!.interestIds);
    } else if (p != null) {
      _interests.addAll(p.interests.map((i) => i.id));
    }

    final hours = widget.change?.hours ?? p?.hours ?? const <OpeningHour>[];
    for (final h in hours) {
      final opens = _parse(h.opensAt), closes = _parse(h.closesAt);
      if (opens != null && closes != null) _hours[h.day] = _Day(true, opens, closes);
    }

    _featured = p?.featured ?? false;
    _hot = p?.hot ?? false;
    _new = p?.isNew ?? false;
  }

  static TimeOfDay? _parse(String value) {
    final parts = value.split(':');
    if (parts.length < 2) return null;
    final h = int.tryParse(parts[0]), m = int.tryParse(parts[1]);
    return h == null || m == null ? null : TimeOfDay(hour: h, minute: m);
  }

  static String _hhmm(TimeOfDay t) => '${t.hour.toString().padLeft(2, '0')}:${t.minute.toString().padLeft(2, '0')}';

  static String _label(TimeOfDay t) {
    final hour = t.hourOfPeriod == 0 ? 12 : t.hourOfPeriod;
    return '$hour:${t.minute.toString().padLeft(2, '0')} ${t.period == DayPeriod.am ? 'AM' : 'PM'}';
  }

  @override
  void dispose() {
    for (final c in [_name, _description, _address, _priceNote, _phone, _email, _website, _facebook]) {
      c.dispose();
    }
    super.dispose();
  }

  // ---- Actions ----

  Future<void> _pickSpot() async {
    final spot = await Navigator.of(context)
        .push<LatLng>(MaterialPageRoute(builder: (_) => LocationPickerScreen(start: _spot), fullscreenDialog: true));
    if (spot != null) setState(() => _spot = spot);
  }

  Future<void> _pickTime(int day, bool opening) async {
    final current = opening ? _hours[day]!.opens : _hours[day]!.closes;
    final picked = await showTimePicker(context: context, initialTime: current, helpText: opening ? 'OPENS AT' : 'CLOSES AT');
    if (picked == null) return;
    setState(() => opening ? _hours[day]!.opens = picked : _hours[day]!.closes = picked);
  }

  // "Same hours every day": copy the first open day to all seven
  void _copyHours(List<int> order) {
    final first = order.map((d) => _hours[d]!).firstWhere((d) => d.open, orElse: () => _hours[order.first]!);
    setState(() {
      for (final d in _hours.values) {
        d
          ..open = true
          ..opens = first.opens
          ..closes = first.closes;
      }
    });
  }

  Future<void> _addPhotos() async {
    if (_photosLeft <= 0) return;
    try {
      // Resized on the phone: smaller uploads, and well under the 4 MB limit
      final picked = await ImagePicker().pickMultiImage(maxWidth: 2400, maxHeight: 2400, imageQuality: 85, limit: _photosLeft);
      if (picked.isEmpty || !mounted) return;
      setState(() => _photos.addAll(picked.take(_photosLeft)));
    } catch (_) {
      if (mounted) showMessage(context, 'Couldn\'t open your photos. Check that Calajuan may use them.');
    }
  }

  Future<void> _submit() async {
    setState(() => _tried = true);
    final formOk = _form.currentState!.validate();
    if (!formOk || _categoryId == null || _spot == null) {
      showMessage(context, 'Some details are missing. Check the highlighted fields.');
      return;
    }

    final fields = <String, dynamic>{
      'name': _name.text.trim(),
      'category_id': _categoryId,
      'description': _description.text.trim(),
      'address': _address.text.trim(),
      'latitude': _spot!.latitude.toStringAsFixed(7),
      'longitude': _spot!.longitude.toStringAsFixed(7),
      'price_level': _priceLevel,
      'price_note': _priceNote.text.trim(),
      'phone': _phone.text.trim(),
      'email': _email.text.trim(),
      'website': _website.text.trim(),
      'facebook': _facebook.text.trim(),
      'interests': _interests.toList(),
      'hours': {
        for (final e in _hours.entries)
          if (e.value.open) '${e.key}': {'open': true, 'opens_at': _hhmm(e.value.opens), 'closes_at': _hhmm(e.value.closes)},
      },
      if (_isAdmin) ...{'is_featured': _featured, 'is_hot': _hot, 'is_new': _new},
    };

    final base = _isAdmin ? '/admin/places' : '/business/places';
    final path = _editing ? '$base/${widget.place!.id}' : base;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      final body = await context.read<AppState>().api.multipart(
        path,
        fields: fields,
        files: [for (final p in _photos) UploadFile('photos[]', p.path)],
        method: _editing ? 'PUT' : 'POST',
      );
      if (!mounted) return;
      context.read<AppState>().placesChanged();
      showMessage(context, body['message'] ?? 'Saved.');
      Navigator.pop(context, true);
    } catch (error, stack) {
      final e = ApiException.from(error, stack);
      if (!mounted) return;
      setState(() => _error = e);
      showMessage(context, e.fieldErrors.isEmpty ? e.message : 'Some details need fixing. Check the highlighted fields.');
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  // ---- Screen ----

  @override
  Widget build(BuildContext context) {
    final state = context.watch<AppState>();
    final theme = Theme.of(context);
    final options = state.options;

    if (options == null) {
      return Scaffold(
        appBar: AppBar(),
        body: Loader<void>(load: state.ensureCatalog, builder: (_, _, _) => const SizedBox.shrink()),
      );
    }

    final title = _editing ? 'Edit ${widget.place!.name}' : 'Add a place';
    // Days Monday first, as on the website
    final dayOrder = options.days.map((d) => int.parse(d.value)).toList();
    final dayNames = {for (final d in options.days) int.parse(d.value): d.label};

    return Scaffold(
      appBar: AppBar(title: Text(title, overflow: TextOverflow.ellipsis)),
      body: Form(
        key: _form,
        autovalidateMode: _tried ? AutovalidateMode.onUserInteraction : AutovalidateMode.disabled,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(Space.s4, Space.s2, Space.s4, Space.s6),
          children: [
            if (!_isAdmin) ...[
              Notice(
                icon: Icons.verified_user_outlined,
                text: _editing && widget.place!.status == 'approved'
                    ? 'Your changes go to the Calajuan team first. Visitors keep seeing the current version until they\'re approved.'
                    : 'The Calajuan team checks every place before it goes live. This usually takes a day or two.',
              ),
              const SizedBox(height: Space.s4),
            ],

            // ---- The basics ----
            _Section(
              title: 'The basics',
              children: [
                TextFormField(
                  controller: _name,
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(labelText: 'Name of the place', errorText: _error?.field('name')),
                  validator: (v) => checkWords(v, empty: 'Enter the name of the place.'),
                ),
                const SizedBox(height: Space.s4),
                DropdownButtonFormField<int>(
                  initialValue: state.categories.any((c) => c.id == _categoryId) ? _categoryId : null,
                  isExpanded: true,
                  decoration: InputDecoration(
                    labelText: 'Type of place',
                    errorText: _error?.field('category_id') ?? (_tried && _categoryId == null ? 'Choose the type of place.' : null),
                  ),
                  items: [for (final c in state.categories) DropdownMenuItem(value: c.id, child: Text(c.name))],
                  onChanged: (v) => setState(() => _categoryId = v),
                ),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _description,
                  maxLines: 6,
                  minLines: 3,
                  maxLength: 5000,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: InputDecoration(
                    labelText: 'Description',
                    hintText: 'What makes it worth a visit? What should visitors know?',
                    alignLabelWithHint: true,
                    errorText: _error?.field('description'),
                  ),
                ),
              ],
            ),

            // ---- Location ----
            _Section(
              title: 'Location',
              subtitle: 'Visitors use the pin for directions.',
              children: [
                TextFormField(
                  controller: _address,
                  validator: optional((v) => checkWords(v, empty: '')),
                  textCapitalization: TextCapitalization.words,
                  decoration: InputDecoration(
                    labelText: 'Address',
                    hintText: 'e.g. Brgy. Dayap, Calauan, Laguna',
                    errorText: _error?.field('address'),
                  ),
                ),
                const SizedBox(height: Space.s4),
                _SpotPreview(spot: _spot, onPick: _pickSpot),
                if (_error?.field('latitude') != null || _error?.field('longitude') != null || (_tried && _spot == null))
                  Padding(
                    padding: const EdgeInsets.only(top: Space.s2),
                    child: Text(
                      _error?.field('latitude') ?? _error?.field('longitude') ?? 'Pin the place on the map.',
                      style: TextStyle(color: theme.colorScheme.error, fontSize: 12.5),
                    ),
                  ),
              ],
            ),

            // ---- Experiences ----
            _Section(
              title: 'Experiences',
              subtitle: 'Pick what visitors can enjoy here. Recommendations use these.',
              children: [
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
                if (_error?.field('interests') != null) _FieldError(_error!.field('interests')!),
              ],
            ),

            // ---- Price ----
            _Section(
              title: 'Price',
              children: [
                Wrap(
                  spacing: Space.s2,
                  runSpacing: Space.s2,
                  children: [
                    ChoiceChip(
                      label: const Text('Not listed'),
                      selected: _priceLevel == null,
                      onSelected: (_) => setState(() => _priceLevel = null),
                    ),
                    for (final p in options.priceLevels)
                      ChoiceChip(
                        label: Text(p.text),
                        selected: _priceLevel == p.level,
                        onSelected: (_) => setState(() => _priceLevel = p.level),
                      ),
                  ],
                ),
                if (_error?.field('price_level') != null) _FieldError(_error!.field('price_level')!),
                const SizedBox(height: Space.s4),
                TextFormField(
                  controller: _priceNote,
                  textCapitalization: TextCapitalization.sentences,
                  decoration: InputDecoration(
                    labelText: 'Price note (optional)',
                    hintText: 'e.g. ₱50 entrance, kids free',
                    errorText: _error?.field('price_note'),
                  ),
                ),
              ],
            ),

            // ---- Opening hours ----
            _Section(
              title: 'Opening hours',
              subtitle: 'Leave every day off if you don\'t want to list them. The same opening and closing time means open 24 hours.',
              children: [
                Align(
                  alignment: Alignment.centerLeft,
                  child: OutlinedButton.icon(
                    onPressed: () => _copyHours(dayOrder),
                    icon: const Icon(Icons.copy_all_outlined, size: 18),
                    label: const Text('Same hours every day'),
                  ),
                ),
                const SizedBox(height: Space.s2),
                for (final day in dayOrder)
                  _DayRow(
                    name: dayNames[day] ?? '',
                    day: _hours[day]!,
                    label: _label,
                    error: _error?.field('hours.$day.opens_at') ?? _error?.field('hours.$day.closes_at') ?? _error?.field('hours.$day'),
                    onToggle: (open) => setState(() => _hours[day]!.open = open),
                    onPick: (opening) => _pickTime(day, opening),
                  ),
                if (_error?.field('hours') != null) _FieldError(_error!.field('hours')!),
              ],
            ),

            // ---- Contact ----
            _Section(
              title: 'Contact',
              subtitle: 'All optional. Shown on the place page.',
              children: [
                TextFormField(
                  controller: _phone,
                  validator: optional((v) => checkPhone(v, empty: '')),
                  keyboardType: TextInputType.phone,
                  decoration: InputDecoration(
                    labelText: 'Phone',
                    prefixIcon: const Icon(Icons.call_outlined),
                    errorText: _error?.field('phone'),
                  ),
                ),
                const SizedBox(height: Space.s3),
                TextFormField(
                  controller: _email,
                  validator: optional(checkEmail),
                  keyboardType: TextInputType.emailAddress,
                  decoration: InputDecoration(
                    labelText: 'Email',
                    prefixIcon: const Icon(Icons.mail_outline),
                    errorText: _error?.field('email'),
                  ),
                ),
                const SizedBox(height: Space.s3),
                TextFormField(
                  controller: _website,
                  keyboardType: TextInputType.url,
                  decoration: InputDecoration(
                    labelText: 'Website',
                    hintText: 'https://',
                    prefixIcon: const Icon(Icons.language),
                    errorText: _error?.field('website'),
                  ),
                ),
                const SizedBox(height: Space.s3),
                TextFormField(
                  controller: _facebook,
                  keyboardType: TextInputType.url,
                  decoration: InputDecoration(
                    labelText: 'Facebook page',
                    hintText: 'https://facebook.com/…',
                    prefixIcon: const Icon(Icons.thumb_up_alt_outlined),
                    errorText: _error?.field('facebook'),
                  ),
                ),
              ],
            ),

            // ---- Photos ----
            _Section(
              title: _editing ? 'Add photos' : 'Photos',
              subtitle: _editing
                  ? 'Change the cover or delete photos on the place\'s page. ${_photosLeft > 0 ? 'You can add $_photosLeft more.' : 'This place has $maxPhotos photos, the most allowed.'}'
                  : 'The first photo becomes the cover. Up to $maxPhotos.',
              children: [
                _NewPhotos(
                  photos: _photos,
                  canAdd: _photosLeft > 0,
                  firstIsCover: _photosAlready == 0,
                  onAdd: _addPhotos,
                  onRemove: (p) => setState(() => _photos.remove(p)),
                ),
                for (final e in (_error?.fieldErrors.entries ?? const <MapEntry<String, String>>[]).where(
                  (e) => e.key.startsWith('photos'),
                ))
                  _FieldError(e.value),
              ],
            ),

            // ---- Labels (admins) ----
            if (_isAdmin)
              _Section(
                title: 'Labels',
                subtitle: 'Shown on the place\'s card.',
                children: [
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Featured'),
                    subtitle: const Text('On the home screen\'s featured list'),
                    value: _featured,
                    onChanged: (v) => setState(() => _featured = v),
                  ),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Hot'),
                    subtitle: const Text('Popular right now'),
                    value: _hot,
                    onChanged: (v) => setState(() => _hot = v),
                  ),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('New'),
                    subtitle: const Text('Recently opened'),
                    value: _new,
                    onChanged: (v) => setState(() => _new = v),
                  ),
                ],
              ),

            if (_error != null && _error!.fieldErrors.isEmpty) ...[
              Notice(text: _error!.message, tone: NoticeTone.danger, icon: Icons.error_outline),
              const SizedBox(height: Space.s4),
            ],
            FilledButton(
              onPressed: _busy ? null : _submit,
              child: Text(
                _busy
                    ? (_photos.isEmpty ? 'Saving…' : 'Uploading photos…')
                    : _isAdmin
                    ? (_editing ? 'Save changes' : 'Add place')
                    : (_editing ? 'Send changes for review' : 'Send for review'),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

// One card of the form
class _Section extends StatelessWidget {
  const _Section({required this.title, this.subtitle, required this.children});
  final String title;
  final String? subtitle;
  final List<Widget> children;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.only(bottom: Space.s4),
      child: Card(
        child: Padding(
          padding: const EdgeInsets.all(Space.s4),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Text(title, style: theme.textTheme.titleLarge),
              if (subtitle != null) ...[const SizedBox(height: 2), Text(subtitle!, style: theme.textTheme.bodySmall)],
              const SizedBox(height: Space.s4),
              ...children,
            ],
          ),
        ),
      ),
    );
  }
}

class _FieldError extends StatelessWidget {
  const _FieldError(this.text);
  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.only(top: Space.s2),
    child: Text(text, style: TextStyle(color: Theme.of(context).colorScheme.error, fontSize: 12.5)),
  );
}

// A small map of where the pin is, and the button to move it
class _SpotPreview extends StatelessWidget {
  const _SpotPreview({required this.spot, required this.onPick});
  final LatLng? spot;
  final VoidCallback onPick;

  @override
  Widget build(BuildContext context) {
    if (spot == null) {
      return OutlinedButton.icon(
        onPressed: onPick,
        icon: const Icon(Icons.add_location_alt_outlined),
        label: const Text('Pin it on the map'),
        style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(56)),
      );
    }
    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(12),
          child: SizedBox(
            height: 160,
            child: FlutterMap(
              key: ValueKey(spot),
              options: MapOptions(
                initialCenter: spot!,
                initialZoom: 16,
                interactionOptions: const InteractionOptions(flags: InteractiveFlag.none),
                onTap: (_, _) => onPick(),
              ),
              children: [
                osmTiles(),
                MarkerLayer(
                  markers: [Marker(point: spot!, width: 40, height: 48, alignment: Alignment.topCenter, child: const MapPin())],
                ),
                const OsmCredit(),
              ],
            ),
          ),
        ),
        const SizedBox(height: Space.s2),
        Row(
          children: [
            Expanded(
              child: Text(
                '${spot!.latitude.toStringAsFixed(5)}, ${spot!.longitude.toStringAsFixed(5)}',
                style: Theme.of(context).textTheme.bodySmall,
              ),
            ),
            TextButton.icon(onPressed: onPick, icon: const Icon(Icons.edit_location_alt_outlined, size: 18), label: const Text('Move pin')),
          ],
        ),
      ],
    );
  }
}

// One day of the opening hours: open or closed, and the two times
class _DayRow extends StatelessWidget {
  const _DayRow({required this.name, required this.day, required this.label, required this.onToggle, required this.onPick, this.error});
  final String name;
  final _Day day;
  final String Function(TimeOfDay) label;
  final ValueChanged<bool> onToggle;
  final ValueChanged<bool> onPick; // true = opening time
  final String? error;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final same = day.opens == day.closes;
    // Day and switch on one line, the times under it: fits small phones with large text
    return Container(
      padding: const EdgeInsets.symmetric(vertical: Space.s1),
      decoration: BoxDecoration(
        border: Border(bottom: BorderSide(color: Palette.line)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Expanded(child: Text(name, style: theme.textTheme.titleSmall)),
              if (!day.open) Text('Closed', style: theme.textTheme.bodyMedium?.copyWith(color: Palette.muted)),
              const SizedBox(width: Space.s2),
              Switch(value: day.open, onChanged: onToggle),
            ],
          ),
          if (day.open)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.s2),
              child: Wrap(
                crossAxisAlignment: WrapCrossAlignment.center,
                spacing: Space.s2,
                runSpacing: Space.s1,
                children: [
                  _TimeButton(text: label(day.opens), onTap: () => onPick(true)),
                  const Text('to'),
                  _TimeButton(text: label(day.closes), onTap: () => onPick(false)),
                  if (same)
                    Text(
                      'Open 24 hours',
                      style: theme.textTheme.bodySmall?.copyWith(color: Palette.leaf700, fontWeight: FontWeight.w600),
                    ),
                ],
              ),
            ),
          if (error != null)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.s2),
              child: _FieldError(error!),
            ),
        ],
      ),
    );
  }
}

class _TimeButton extends StatelessWidget {
  const _TimeButton({required this.text, required this.onTap});
  final String text;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => TextButton(
    onPressed: onTap,
    style: TextButton.styleFrom(
      padding: const EdgeInsets.symmetric(horizontal: 8),
      minimumSize: const Size(0, 40),
      foregroundColor: Palette.ink,
      backgroundColor: Palette.surfaceAlt,
    ),
    child: Text(text, style: const TextStyle(fontWeight: FontWeight.w600)),
  );
}

// Photos picked on the phone, not uploaded yet
class _NewPhotos extends StatelessWidget {
  const _NewPhotos({required this.photos, required this.canAdd, required this.firstIsCover, required this.onAdd, required this.onRemove});
  final List<XFile> photos;
  final bool canAdd;
  final bool firstIsCover; // a new place: its first photo becomes the cover
  final VoidCallback onAdd;
  final ValueChanged<XFile> onRemove;

  @override
  Widget build(BuildContext context) {
    return Wrap(
      spacing: Space.s2,
      runSpacing: Space.s2,
      children: [
        for (final (i, p) in photos.indexed)
          SizedBox(
            width: 96,
            height: 96,
            child: Stack(
              fit: StackFit.expand,
              children: [
                ClipRRect(
                  borderRadius: BorderRadius.circular(10),
                  child: Image.file(File(p.path), fit: BoxFit.cover, cacheWidth: 300),
                ),
                if (i == 0 && firstIsCover)
                  Positioned(
                    left: 4,
                    bottom: 4,
                    child: Container(
                      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 2),
                      decoration: BoxDecoration(color: Palette.strongFill.withValues(alpha: 0.9), borderRadius: BorderRadius.circular(6)),
                      child: const Text(
                        'Cover',
                        style: TextStyle(color: Colors.white, fontSize: 11, fontWeight: FontWeight.w700),
                      ),
                    ),
                  ),
                Positioned(
                  right: 2,
                  top: 2,
                  child: IconButton.filled(
                    tooltip: 'Remove photo',
                    onPressed: () => onRemove(p),
                    iconSize: 16,
                    constraints: const BoxConstraints(minWidth: 30, minHeight: 30),
                    padding: EdgeInsets.zero,
                    style: IconButton.styleFrom(backgroundColor: Colors.black54),
                    icon: const Icon(Icons.close, color: Colors.white),
                  ),
                ),
              ],
            ),
          ),
        if (canAdd)
          SizedBox(
            width: 96,
            height: 96,
            child: OutlinedButton(
              onPressed: onAdd,
              style: OutlinedButton.styleFrom(
                padding: EdgeInsets.zero,
                shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(10)),
              ),
              child: const Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(Icons.add_photo_alternate_outlined),
                  SizedBox(height: 4),
                  Text('Add', style: TextStyle(fontSize: 13)),
                ],
              ),
            ),
          ),
      ],
    );
  }
}
