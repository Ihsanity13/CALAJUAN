// THE APP'S DATA, read from the API's JSON (shapes in docs/api.md).
// Every reader is forgiving: a missing optional field becomes null or an empty list.

import '../config.dart';

typedef Json = Map<String, dynamic>;

// Photo links. In development the server names itself "localhost", which on a phone
// or emulator is the phone itself: point those links at the API's address instead.
String? _url(dynamic v) {
  if (v is! String || v.isEmpty) return null;
  final uri = Uri.tryParse(v);
  if (uri == null || !const {'localhost', '127.0.0.1'}.contains(uri.host)) return v;
  final api = Uri.parse(Config.apiBaseUrl);
  return uri.replace(scheme: api.scheme, host: api.host, port: api.port).toString();
}

List<T> _list<T>(dynamic value, T Function(Json) read) =>
    value is List ? value.whereType<Map>().map((e) => read(Json.from(e))).toList() : <T>[];

double? _double(dynamic v) => v == null ? null : (v is num ? v.toDouble() : double.tryParse('$v'));
int? _int(dynamic v) => v == null ? null : (v is num ? v.toInt() : int.tryParse('$v'));
DateTime? _date(dynamic v) => v is String ? DateTime.tryParse(v)?.toLocal() : null;

// "Ana Reyes" => "AR" (up to two letters, for a profile without a photo)
String initialsOf(String name) =>
    name.trim().split(RegExp(r'\s+')).where((w) => w.isNotEmpty).take(2).map((w) => w[0].toUpperCase()).join();

class User {
  User({
    required this.id,
    required this.name,
    required this.email,
    required this.role,
    this.avatarUrl,
    this.createdAt,
    this.hasPreferences,
    this.verificationStatus,
    this.emailVerified = true,
  });

  final int id;
  final String name;
  final String email;
  final String role; // user / owner / admin
  final String? avatarUrl; // null = show the initials
  final DateTime? createdAt;
  final bool? hasPreferences;
  final String? verificationStatus; // owners: draft / pending / approved / rejected
  // false = they haven't opened the "Confirm your email" link yet (saving and reviews wait)
  final bool emailVerified;

  bool get isVisitor => role == 'user';
  bool get isOwner => role == 'owner';
  bool get isAdmin => role == 'admin';
  bool get isVerifiedOwner => isOwner && verificationStatus == 'approved';

  String get initials => initialsOf(name);

  factory User.fromJson(Json j) => User(
    id: _int(j['id'])!,
    name: j['name'] ?? '',
    email: j['email'] ?? '',
    role: j['role'] ?? 'user',
    avatarUrl: _url(j['avatar_url']),
    createdAt: _date(j['created_at']),
    hasPreferences: j['has_preferences'] as bool?,
    verificationStatus: j['verification_status'] as String?,
    emailVerified: j['email_verified'] as bool? ?? true,
  );
}

class PlaceType {
  PlaceType({required this.id, required this.name, this.placesCount});
  final int id;
  final String name;
  final int? placesCount;

  factory PlaceType.fromJson(Json j) => PlaceType(id: _int(j['id'])!, name: j['name'] ?? '', placesCount: _int(j['places_count']));
}

class Interest {
  Interest({required this.id, required this.name, required this.color, this.placesCount});
  final int id;
  final String name;
  final String color;
  final int? placesCount;

  factory Interest.fromJson(Json j) =>
      Interest(id: _int(j['id'])!, name: j['name'] ?? '', color: j['color'] ?? 'gray', placesCount: _int(j['places_count']));
}

class Price {
  Price({required this.level, required this.symbol, required this.label});
  final int level;
  final String symbol;
  final String label;

  // "₱₱ · Mid-range", or just "Free"
  String get text => symbol == label ? label : '$symbol · $label';

  static Price? fromJson(dynamic j) =>
      j is Map ? Price(level: _int(j['level']) ?? 0, symbol: j['symbol'] ?? '', label: j['label'] ?? '') : null;
}

class PlaceImage {
  PlaceImage({required this.id, required this.url, required this.isPrimary});
  final int id;
  final String url;
  final bool isPrimary;

  factory PlaceImage.fromJson(Json j) => PlaceImage(id: _int(j['id'])!, url: _url(j['url']) ?? '', isPrimary: j['is_primary'] == true);
}

class OpeningHour {
  OpeningHour({required this.day, required this.dayName, required this.opensAt, required this.closesAt, required this.label});
  final int day; // 0 Sunday ... 6 Saturday
  final String dayName;
  final String opensAt; // "08:00"
  final String closesAt;
  final String label; // "8:00 AM – 5:00 PM"

  factory OpeningHour.fromJson(Json j) => OpeningHour(
    day: _int(j['day']) ?? 0,
    dayName: j['day_name'] ?? '',
    opensAt: j['opens_at'] ?? '',
    closesAt: j['closes_at'] ?? '',
    label: j['label'] ?? '',
  );
}

// A place in a list (a card), or in full (the place screen). The full-only
// fields are empty or null on cards.
class Place {
  Place({
    required this.id,
    required this.name,
    this.category,
    this.address,
    required this.latitude,
    required this.longitude,
    this.coverImage,
    this.interests = const [],
    this.price,
    this.ratingAverage,
    this.ratingCount = 0,
    this.featured = false,
    this.hot = false,
    this.isNew = false,
    this.description,
    this.priceNote,
    this.phone,
    this.email,
    this.website,
    this.facebook,
    this.hours = const [],
    this.openNow,
    this.images = const [],
    this.googleMapsUrl,
    this.status,
    this.rejectionReason,
    this.ownerName,
    this.hasPendingChange = false,
  });

  final int id;
  final String name;
  final PlaceType? category;
  final String? address;
  final double latitude;
  final double longitude;
  final String? coverImage;
  final List<Interest> interests;
  final Price? price;
  final double? ratingAverage;
  final int ratingCount;
  final bool featured;
  final bool hot;
  final bool isNew;

  final String? description;
  final String? priceNote;
  final String? phone;
  final String? email;
  final String? website;
  final String? facebook;
  final List<OpeningHour> hours;
  final bool? openNow;
  final List<PlaceImage> images;
  final String? googleMapsUrl;

  // Owners and admins only
  final String? status; // pending / approved / rejected
  final String? rejectionReason;
  final String? ownerName;
  final bool hasPendingChange;

  bool get hasContact => [phone, email, website, facebook].any((v) => v != null && v.isNotEmpty);

  factory Place.fromJson(Json j) {
    final rating = j['rating'] is Map ? j['rating'] as Map : const {};
    final labels = j['labels'] is Map ? j['labels'] as Map : const {};
    final contact = j['contact'] is Map ? j['contact'] as Map : const {};
    return Place(
      id: _int(j['id'])!,
      name: j['name'] ?? '',
      category: j['category'] is Map ? PlaceType.fromJson(Json.from(j['category'])) : null,
      address: j['address'],
      latitude: _double(j['latitude']) ?? 0,
      longitude: _double(j['longitude']) ?? 0,
      coverImage: _url(j['cover_image']),
      interests: _list(j['interests'], Interest.fromJson),
      price: Price.fromJson(j['price']),
      ratingAverage: _double(rating['average']),
      ratingCount: _int(rating['count']) ?? 0,
      featured: labels['featured'] == true,
      hot: labels['hot'] == true,
      isNew: labels['new'] == true,
      description: j['description'],
      priceNote: j['price_note'],
      phone: contact['phone'],
      email: contact['email'],
      website: contact['website'],
      facebook: contact['facebook'],
      hours: _list(j['hours'], OpeningHour.fromJson),
      openNow: j['open_now'] as bool?,
      images: _list(j['images'], PlaceImage.fromJson),
      googleMapsUrl: j['google_maps_url'],
      status: j['status'],
      rejectionReason: j['rejection_reason'],
      ownerName: j['owner'] is Map ? j['owner']['name'] : null,
      hasPendingChange: j['has_pending_change'] == true,
    );
  }
}

class Review {
  Review({
    required this.id,
    required this.rating,
    this.comment,
    required this.authorName,
    this.authorAvatarUrl,
    required this.isMine,
    this.createdAt,
    this.updatedAt,
  });
  final int id;
  final int rating;
  final String? comment;
  final String authorName;
  final String? authorAvatarUrl;
  final bool isMine;
  final DateTime? createdAt;
  final DateTime? updatedAt;

  // Changed after it was posted (a minute's grace for the first save)
  bool get isEdited => createdAt != null && updatedAt != null && updatedAt!.difference(createdAt!).inMinutes >= 1;

  factory Review.fromJson(Json j) => Review(
    id: _int(j['id'])!,
    rating: _int(j['rating']) ?? 0,
    comment: j['comment'],
    authorName: (j['author'] is Map ? j['author']['name'] : null) ?? 'A visitor',
    authorAvatarUrl: j['author'] is Map ? _url(j['author']['avatar_url']) : null,
    isMine: j['is_mine'] == true,
    createdAt: _date(j['created_at']),
    updatedAt: _date(j['updated_at']),
  );
}

// ---- The visitor's own lists ----

// "Want to go" (not visited yet) or "Been there"
enum SavedList {
  want('want', 'Want to go'),
  visited('visited', 'Been there');

  const SavedList(this.key, this.label);
  final String key;
  final String label;
}

// How the saved places are sorted (the same choices as the website)
enum SavedSort {
  recent('recent', 'Recently saved'),
  name('name', 'Name (A to Z)'),
  rating('rating', 'Top rated'),
  distance('distance', 'Nearest to me');

  const SavedSort(this.key, this.label);
  final String key;
  final String label;
}

// A saved place: the card, plus the visitor's own details
class SavedPlace {
  SavedPlace({required this.place, this.savedAt, this.visitedAt, this.note, this.distanceKm, this.reviewed = false});
  final Place place;
  final DateTime? savedAt;
  final DateTime? visitedAt; // null = Want to go
  final String? note; // private
  final double? distanceKm; // when the location was sent
  final bool reviewed;

  bool get visited => visitedAt != null;

  factory SavedPlace.fromJson(Json j) {
    final saved = j['saved'] is Map ? Json.from(j['saved']) : <String, dynamic>{};
    return SavedPlace(
      place: Place.fromJson(j),
      savedAt: _date(saved['saved_at']),
      visitedAt: _date(saved['visited_at']),
      note: saved['note'],
      distanceKm: _double(saved['distance_km']),
      reviewed: saved['reviewed'] == true,
    );
  }
}

// GET /saved: the places, how many are in each list, and the types among them
class SavedPage {
  SavedPage({required this.places, required this.counts, required this.categories});
  final List<SavedPlace> places;
  final Map<SavedList, int> counts;
  final List<PlaceType> categories;

  static Map<SavedList, int> countsFrom(dynamic j) {
    final m = j is Map ? j : const {};
    return {for (final list in SavedList.values) list: _int(m[list.key]) ?? 0};
  }

  factory SavedPage.fromJson(Json j) {
    final meta = j['meta'] is Map ? Json.from(j['meta']) : <String, dynamic>{};
    return SavedPage(
      places: _list(j['data'], SavedPlace.fromJson),
      counts: countsFrom(meta['counts']),
      categories: _list(meta['categories'], PlaceType.fromJson),
    );
  }
}

// One of the visitor's reviews, with its place (placeIsLive false = taken offline)
class MyReview {
  MyReview({required this.review, required this.place, required this.placeIsLive});
  final Review review;
  final Place place;
  final bool placeIsLive;

  factory MyReview.fromJson(Json j) =>
      MyReview(review: Review.fromJson(j), place: Place.fromJson(Json.from(j['place'] as Map)), placeIsLive: j['place_is_live'] == true);
}

// GET /profile
class Profile {
  Profile({required this.user, required this.want, required this.visited, required this.reviews});
  final User user;
  final int want;
  final int visited;
  final List<MyReview> reviews;

  factory Profile.fromJson(Json j) {
    final counts = j['counts'] is Map ? j['counts'] as Map : const {};
    return Profile(
      user: User.fromJson(Json.from(j['user'] as Map)),
      want: _int(counts['want']) ?? 0,
      visited: _int(counts['visited']) ?? 0,
      reviews: _list(j['reviews'], MyReview.fromJson),
    );
  }
}

// The place screen's extras for the logged-in user
class PlaceMeta {
  PlaceMeta({this.isSaved, this.canReview = false, this.myReview, this.directionsEnabled = false});
  final bool? isSaved; // null = not a visitor
  final bool canReview;
  final Review? myReview;
  final bool directionsEnabled;

  factory PlaceMeta.fromJson(Json j) => PlaceMeta(
    isSaved: j['is_saved'] as bool?,
    canReview: j['can_review'] == true,
    myReview: j['my_review'] is Map ? Review.fromJson(Json.from(j['my_review'])) : null,
    directionsEnabled: j['directions_enabled'] == true,
  );
}

// One page of a long list (places, reviews)
class Paged<T> {
  Paged({required this.items, required this.page, required this.lastPage, required this.total});
  final List<T> items;
  final int page;
  final int lastPage;
  final int total;

  bool get hasMore => page < lastPage;

  factory Paged.fromJson(Json j, T Function(Json) read) {
    final meta = j['meta'] is Map ? j['meta'] as Map : const {};
    return Paged(
      items: _list(j['data'], read),
      page: _int(meta['current_page']) ?? 1,
      lastPage: _int(meta['last_page']) ?? 1,
      total: _int(meta['total']) ?? 0,
    );
  }
}

class ForecastDay {
  ForecastDay({required this.date, required this.condition, required this.icon, required this.high, required this.low, this.rainChance});
  final DateTime date;
  final String condition;
  final String icon;
  final int high;
  final int low;
  final int? rainChance;

  factory ForecastDay.fromJson(Json j) => ForecastDay(
    date: DateTime.parse(j['date']),
    condition: j['condition'] ?? '',
    icon: j['icon'] ?? 'cloud',
    high: _int(j['high']) ?? 0,
    low: _int(j['low']) ?? 0,
    rainChance: _int(j['rain_chance']),
  );
}

class Weather {
  Weather({
    required this.temperature,
    required this.condition,
    required this.icon,
    this.rainChance,
    required this.severe,
    this.updated,
    this.tips = const [],
    this.forecast = const [],
  });
  final int temperature;
  final String condition;
  final String icon; // sun, moon, cloud, rain, storm
  final int? rainChance;
  final bool severe;
  final String? updated; // "8:30 PM"
  final List<String> tips;
  final List<ForecastDay> forecast;

  factory Weather.fromJson(Json j) => Weather(
    temperature: _int(j['temperature']) ?? 0,
    condition: j['condition'] ?? '',
    icon: j['icon'] ?? 'cloud',
    rainChance: _int(j['rain_chance']),
    severe: j['severe'] == true,
    updated: j['updated'],
    tips: j['tips'] is List ? (j['tips'] as List).map((t) => '${(t as Map)['text']}').toList() : const [],
    forecast: _list(j['forecast'], ForecastDay.fromJson),
  );
}

class RouteStep {
  RouteStep({required this.text, this.maneuver, this.distanceM});
  final String text;
  final String? maneuver;
  final int? distanceM; // to the next step; null on the last

  factory RouteStep.fromJson(Json j) => RouteStep(text: j['text'] ?? '', maneuver: j['maneuver'], distanceM: _int(j['distance_m']));
}

class TravelRoute {
  TravelRoute({
    required this.mode,
    required this.distanceM,
    required this.durationS,
    required this.trafficDelayS,
    required this.arrival,
    required this.points,
    required this.steps,
    required this.credit,
  });
  final String mode; // car / walk
  final int distanceM;
  final int durationS;
  final int trafficDelayS;
  final DateTime? arrival;
  final List<(double, double)> points;
  final List<RouteStep> steps;
  final String credit;

  factory TravelRoute.fromJson(Json j) => TravelRoute(
    mode: j['mode'] ?? 'car',
    distanceM: _int(j['distance_m']) ?? 0,
    durationS: _int(j['duration_s']) ?? 0,
    trafficDelayS: _int(j['traffic_delay_s']) ?? 0,
    arrival: _date(j['arrival']),
    points: j['points'] is List ? (j['points'] as List).whereType<List>().map((p) => (_double(p[0])!, _double(p[1])!)).toList() : const [],
    steps: _list(j['steps'], RouteStep.fromJson),
    credit: j['credit'] ?? 'Route © TomTom',
  );
}

class Recommendation {
  Recommendation({
    required this.place,
    required this.matchedInterests,
    this.distanceKm,
    required this.matchesType,
    required this.priceUnknown,
  });
  final Place place;
  final List<Interest> matchedInterests;
  final double? distanceKm;
  final bool matchesType;
  final bool priceUnknown;

  factory Recommendation.fromJson(Json j) {
    final reasons = j['reasons'] is Map ? Json.from(j['reasons']) : <String, dynamic>{};
    return Recommendation(
      place: Place.fromJson(Json.from(j['place'])),
      matchedInterests: _list(reasons['matched_interests'], Interest.fromJson),
      distanceKm: _double(reasons['distance_km']),
      matchesType: reasons['matches_type'] == true,
      priceUnknown: reasons['price_unknown'] == true,
    );
  }
}

class Preferences {
  Preferences({
    required this.isSet,
    this.interests = const [],
    this.categories = const [],
    this.budget,
    required this.budgetLabel,
    this.distance,
    required this.distanceLabel,
  });
  final bool isSet;
  final List<Interest> interests;
  final List<PlaceType> categories;
  final int? budget;
  final String budgetLabel;
  final int? distance;
  final String distanceLabel;

  factory Preferences.fromJson(Json j) => Preferences(
    isSet: j['is_set'] == true,
    interests: _list(j['interests'], Interest.fromJson),
    categories: _list(j['categories'], PlaceType.fromJson),
    budget: _int(j['budget']),
    budgetLabel: j['budget_label'] ?? 'Any price',
    distance: _int(j['distance']),
    distanceLabel: j['distance_label'] ?? 'Any distance',
  );
}

// A fixed choice from /options: value + label (+ hint)
class Choice {
  Choice(this.value, this.label, [this.hint]);
  final String value;
  final String label;
  final String? hint;
}

class Options {
  Options({
    required this.priceLevels,
    required this.budgets,
    required this.distances,
    required this.sorts,
    required this.days,
    required this.interestColors,
    required this.registrationTypes,
    required this.applicantRoles,
    required this.directionsEnabled,
  });

  final List<Price> priceLevels;
  final List<Choice> budgets; // value = level
  final List<Choice> distances; // value = km
  final List<Choice> sorts;
  final List<Choice> days; // value = day number, Monday first
  final List<Choice> interestColors;
  final List<Choice> registrationTypes;
  final List<Choice> applicantRoles;
  final bool directionsEnabled;

  static List<Choice> _choices(dynamic list, String valueKey, [String labelKey = 'label', String? hintKey]) => list is List
      ? list
            .whereType<Map>()
            .map((m) => Choice('${m[valueKey]}', '${m[labelKey]}', hintKey != null ? m[hintKey] as String? : null))
            .toList()
      : [];

  factory Options.fromJson(Json j) => Options(
    priceLevels: j['price_levels'] is List ? (j['price_levels'] as List).map(Price.fromJson).whereType<Price>().toList() : [],
    budgets: _choices(j['budgets'], 'level', 'label', 'hint'),
    distances: _choices(j['distances'], 'km', 'label', 'hint'),
    sorts: _choices(j['sorts'], 'value'),
    days: _choices(j['days'], 'day', 'name'),
    interestColors: _choices(j['interest_colors'], 'value'),
    registrationTypes: _choices(j['registration_types'], 'value'),
    applicantRoles: _choices(j['applicant_roles'], 'value'),
    directionsEnabled: j['directions_enabled'] == true,
  );
}

class Verification {
  Verification({
    required this.id,
    required this.status,
    this.rejectionReason,
    required this.canBeSent,
    this.businessName,
    this.categoryId,
    this.categoryName,
    this.businessAddress,
    this.businessPhone,
    this.applicantRole,
    this.applicantRoleLabel,
    this.registrationType,
    this.registrationTypeLabel,
    this.registrationNumber,
    required this.hasDocument,
    required this.documentIsPdf,
    this.documentUrl,
    this.userName,
    this.userEmail,
    this.updatedAt,
  });

  final int id;
  final String status;
  final String? rejectionReason;
  final bool canBeSent;
  final String? businessName;
  final int? categoryId;
  final String? categoryName;
  final String? businessAddress;
  final String? businessPhone;
  final String? applicantRole;
  final String? applicantRoleLabel;
  final String? registrationType;
  final String? registrationTypeLabel;
  final String? registrationNumber;
  final bool hasDocument;
  final bool documentIsPdf;
  final String? documentUrl;
  final String? userName;
  final String? userEmail;
  final DateTime? updatedAt;

  factory Verification.fromJson(Json j) => Verification(
    id: _int(j['id'])!,
    status: j['status'] ?? 'draft',
    rejectionReason: j['rejection_reason'],
    canBeSent: j['can_be_sent'] == true,
    businessName: j['business_name'],
    categoryId: _int(j['category_id']),
    categoryName: j['category'] is Map ? j['category']['name'] : null,
    businessAddress: j['business_address'],
    businessPhone: j['business_phone'],
    applicantRole: j['applicant_role'],
    applicantRoleLabel: j['applicant_role_label'],
    registrationType: j['registration_type'],
    registrationTypeLabel: j['registration_type_label'],
    registrationNumber: j['registration_number'],
    hasDocument: j['has_document'] == true,
    documentIsPdf: j['document_is_pdf'] == true,
    documentUrl: j['document_url'],
    userName: j['user'] is Map ? j['user']['name'] : null,
    userEmail: j['user'] is Map ? j['user']['email'] : null,
    updatedAt: _date(j['updated_at']),
  );
}

class Difference {
  Difference(this.label, this.current, this.proposed);
  final String label;
  final String current;
  final String proposed;
}

// An owner's proposed change to a live place
class PlaceChange {
  PlaceChange({
    required this.id,
    required this.status,
    this.rejectionReason,
    this.submittedAt,
    this.placeId,
    this.placeName,
    this.placeCover,
    this.submittedBy,
    this.fields = const {},
    this.interestIds = const [],
    this.hours = const [],
    this.images = const [],
    this.changed = const [],
    this.differences = const [],
  });

  final int id;
  final String status;
  final String? rejectionReason;
  final DateTime? submittedAt;
  final int? placeId;
  final String? placeName;
  final String? placeCover;
  final String? submittedBy;
  final Json fields;
  final List<int> interestIds;
  final List<OpeningHour> hours;
  final List<PlaceImage> images;
  final List<String> changed;
  final List<Difference> differences;

  factory PlaceChange.fromJson(Json j) {
    final proposed = j['proposed'] is Map ? Json.from(j['proposed']) : <String, dynamic>{};
    final place = j['place'] is Map ? j['place'] as Map : null;
    return PlaceChange(
      id: _int(j['id'])!,
      status: j['status'] ?? 'pending',
      rejectionReason: j['rejection_reason'],
      submittedAt: _date(j['submitted_at']),
      placeId: _int(place?['id']),
      placeName: place?['name'],
      placeCover: _url(place?['cover_image']),
      submittedBy: j['submitted_by'] is Map ? j['submitted_by']['name'] : null,
      fields: proposed['fields'] is Map ? Json.from(proposed['fields']) : {},
      interestIds: proposed['interests'] is List ? (proposed['interests'] as List).map((e) => _int(e)!).toList() : [],
      hours: _list(proposed['hours'], (h) => OpeningHour.fromJson({...h, 'label': ''})),
      images: _list(j['images'], PlaceImage.fromJson),
      changed: j['changed'] is List ? (j['changed'] as List).map((e) => '$e').toList() : [],
      differences: j['differences'] is List
          ? (j['differences'] as List)
                .whereType<Map>()
                .map((d) => Difference('${d['label']}', '${d['current']}', '${d['proposed']}'))
                .toList()
          : [],
    );
  }
}

// An owner's place with its approval story
class OwnerPlace {
  OwnerPlace({required this.place, this.pendingChange, this.latestChangeStatus, this.latestChangeReason});
  final Place place;
  final PlaceChange? pendingChange;
  final String? latestChangeStatus;
  final String? latestChangeReason;

  factory OwnerPlace.fromJson(Json j) => OwnerPlace(
    place: Place.fromJson(Json.from(j['place'])),
    pendingChange: j['pending_change'] is Map ? PlaceChange.fromJson(Json.from(j['pending_change'])) : null,
    latestChangeStatus: j['latest_change'] is Map ? j['latest_change']['status'] : null,
    latestChangeReason: j['latest_change'] is Map ? j['latest_change']['rejection_reason'] : null,
  );
}
