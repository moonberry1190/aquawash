import 'package:flutter/material.dart';

import '../branding/brand_assets.dart';

/// The official brand logo (PNG). Use for splash, auth, and headers — not for inline car/vehicle affordances.
class BrandLogo extends StatelessWidget {
  const BrandLogo({
    super.key,
    this.height = 100,
    this.width,
    this.fit = BoxFit.contain,
  });

  final double height;
  final double? width;
  final BoxFit fit;

  @override
  Widget build(BuildContext context) {
    return Image.asset(
      kBrandLogoAsset,
      height: height,
      width: width,
      fit: fit,
      filterQuality: FilterQuality.high,
      gaplessPlayback: true,
    );
  }
}
