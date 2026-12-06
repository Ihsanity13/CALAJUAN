import 'package:material_ui/material_ui.dart';

import '../api/models.dart';
import '../theme.dart';

// A PERSON'S ROUND PICTURE: their profile photo, or their initials on green
// (no photo, still loading, or the photo can't be loaded). The same as the website's.
class UserAvatar extends StatelessWidget {
  const UserAvatar({super.key, required this.name, this.url, this.size = 40});
  final String name;
  final String? url;
  final double size;

  @override
  Widget build(BuildContext context) {
    final initials = Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(color: Palette.primary, shape: BoxShape.circle),
      child: Text(
        initialsOf(name),
        style: TextStyle(color: Colors.white, fontWeight: FontWeight.w700, fontSize: size * 0.38, height: 1),
      ),
    );

    return Semantics(
      // The name is always written next to it: nothing more to read out
      excludeSemantics: true,
      child: SizedBox.square(
        dimension: size,
        child: url == null
            ? initials
            : ClipOval(
                child: Image.network(
                  url!,
                  width: size,
                  height: size,
                  fit: BoxFit.cover,
                  errorBuilder: (_, _, _) => initials,
                  loadingBuilder: (context, child, progress) => progress == null ? child : initials,
                ),
              ),
      ),
    );
  }
}
