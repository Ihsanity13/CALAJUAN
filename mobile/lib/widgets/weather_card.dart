import 'package:material_ui/material_ui.dart';
import 'package:provider/provider.dart';

import '../api/models.dart';
import '../state/app_state.dart';
import '../theme.dart';

// TODAY'S WEATHER IN CALAUAN, and the next days when [forecast] is on.
// Hides itself completely when the weather service is down (like the website).
class WeatherCard extends StatefulWidget {
  const WeatherCard({super.key, this.forecast = false});
  final bool forecast;

  @override
  State<WeatherCard> createState() => _WeatherCardState();
}

class _WeatherCardState extends State<WeatherCard> {
  Weather? _weather;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    try {
      final body = await context.read<AppState>().api.get('/weather');
      if (body['data'] is Map && mounted) setState(() => _weather = Weather.fromJson(Json.from(body['data'])));
    } catch (_) {
      // No weather: the card stays hidden
    }
  }

  static IconData icon(String name) => switch (name) {
    'sun' => Icons.wb_sunny_outlined,
    'moon' => Icons.nightlight_outlined,
    'rain' => Icons.water_drop_outlined,
    'storm' => Icons.thunderstorm_outlined,
    _ => Icons.cloud_outlined,
  };

  // Spoken names: "Tomorrow", then "Wed", "Thu"... (days that already started are dropped).
  // On screen every day shows its short weekday, so the five columns stay even.
  static const _short = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];

  static List<(String, ForecastDay)> _named(List<ForecastDay> days) {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    const names = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    return [
      for (final d in days)
        if (DateTime(d.date.year, d.date.month, d.date.day).isAfter(today))
          (DateTime(d.date.year, d.date.month, d.date.day).difference(today).inDays == 1 ? 'Tomorrow' : names[d.date.weekday - 1], d),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final w = _weather;
    if (w == null) return const SizedBox.shrink();
    final theme = Theme.of(context);
    final days = widget.forecast ? _named(w.forecast) : const <(String, ForecastDay)>[];

    return Card(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(16),
        side: BorderSide(color: w.severe ? Palette.fruit700 : Palette.line, width: w.severe ? 2 : 1),
      ),
      child: Padding(
        padding: const EdgeInsets.all(Space.s4),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Semantics(
              label:
                  'Weather in Calauan: ${w.condition}, ${w.temperature} degrees'
                  '${w.rainChance != null ? ', ${w.rainChance}% chance of rain' : ''}',
              excludeSemantics: true,
              child: Row(
                children: [
                  Container(
                    width: 52,
                    height: 52,
                    decoration: const BoxDecoration(color: Palette.fruit100, shape: BoxShape.circle),
                    child: Icon(icon(w.icon), color: Palette.skinText, size: 28),
                  ),
                  const SizedBox(width: Space.s3),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text('Weather in Calauan', style: theme.textTheme.bodySmall),
                        Row(
                          crossAxisAlignment: CrossAxisAlignment.baseline,
                          textBaseline: TextBaseline.alphabetic,
                          children: [
                            Text('${w.temperature}°', style: theme.textTheme.headlineMedium),
                            const SizedBox(width: Space.s2),
                            Flexible(
                              child: Text(w.condition, style: theme.textTheme.titleMedium, overflow: TextOverflow.ellipsis),
                            ),
                          ],
                        ),
                        if (w.rainChance != null || w.updated != null)
                          Text(
                            [
                              if (w.rainChance != null) '${w.rainChance}% chance of rain',
                              if (w.updated != null) 'Updated ${w.updated}',
                            ].join(' · '),
                            style: theme.textTheme.bodySmall,
                          ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            if (w.tips.isNotEmpty) ...[
              const SizedBox(height: Space.s3),
              Wrap(
                spacing: 6,
                runSpacing: 6,
                children: [
                  for (final tip in w.tips)
                    Container(
                      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
                      decoration: BoxDecoration(color: Palette.leaf050, borderRadius: BorderRadius.circular(999)),
                      child: Text(
                        tip,
                        style: const TextStyle(fontSize: 13, fontWeight: FontWeight.w600, color: Palette.leaf900),
                      ),
                    ),
                ],
              ),
            ],
            if (days.isNotEmpty) ...[
              const SizedBox(height: Space.s4),
              const Divider(),
              const SizedBox(height: Space.s3),
              Text('Next ${days.length} days', style: theme.textTheme.labelMedium?.copyWith(color: Palette.muted)),
              const SizedBox(height: Space.s2),
              Row(
                // Top-aligned, so days with and without a rain line start level
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  for (final (label, d) in days)
                    Expanded(
                      child: Semantics(
                        label:
                            '$label: ${d.condition}, high ${d.high}°, low ${d.low}°'
                            '${d.rainChance != null ? ', ${d.rainChance}% chance of rain' : ''}',
                        excludeSemantics: true,
                        child: Column(
                          children: [
                            Text(
                              _short[d.date.weekday - 1],
                              style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w600),
                              maxLines: 1,
                            ),
                            const SizedBox(height: 4),
                            Icon(icon(d.icon), size: 22, color: Palette.leaf700),
                            const SizedBox(height: 4),
                            Text('${d.high}°', style: const TextStyle(fontWeight: FontWeight.w700)),
                            Text('${d.low}°', style: theme.textTheme.bodySmall),
                            if (d.rainChance != null && d.rainChance! >= 30)
                              Text(
                                '${d.rainChance}%',
                                style: const TextStyle(fontSize: 11.5, color: Color(0xFF1D4E7A), fontWeight: FontWeight.w600),
                              ),
                          ],
                        ),
                      ),
                    ),
                ],
              ),
            ],
          ],
        ),
      ),
    );
  }
}
