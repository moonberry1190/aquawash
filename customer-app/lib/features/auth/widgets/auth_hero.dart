import 'package:flutter/material.dart';

import '../../../core/widgets/brand_logo.dart';

/// Brand header for Login, Register, and similar auth screens.
class AuthHero extends StatelessWidget {
  const AuthHero({super.key, this.height = 220});

  final double height;

  @override
  Widget build(BuildContext context) {
    return Container(
      height: height,
      width: double.infinity,
      decoration: const BoxDecoration(
        gradient: LinearGradient(
          begin: Alignment.topCenter,
          end: Alignment.bottomCenter,
          colors: [Color(0xFFCFE0FF), Color(0xFFE8F1FF)],
        ),
        borderRadius: BorderRadius.only(
          bottomLeft: Radius.circular(36),
          bottomRight: Radius.circular(36),
        ),
      ),
      child: Center(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(32, 12, 32, 8),
          child: FittedBox(
            fit: BoxFit.contain,
            child: BrandLogo(
              height: 120,
              fit: BoxFit.contain,
            ),
          ),
        ),
      ),
    );
  }
}
