import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

class HelpSupportScreen extends StatelessWidget {
  const HelpSupportScreen({super.key});

  static final Uri _emailUri = Uri(
    scheme: 'mailto',
    path: 'support@aquawash.pk',
    queryParameters: {
      'subject': 'AquaWash Customer Support',
    },
  );

  static final Uri _phoneUri = Uri(
    scheme: 'tel',
    path: '+923001112233',
  );

  static final Uri _whatsAppUri = Uri.parse('https://wa.me/923001112233');

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Help & support')),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
        children: [
          _SupportTile(
            icon: Icons.chat_bubble_outline_rounded,
            title: 'WhatsApp support',
            subtitle: 'Chat with our support team for quick help.',
            onTap: () => _open(context, _whatsAppUri),
          ),
          _SupportTile(
            icon: Icons.call_outlined,
            title: 'Call support',
            subtitle: 'Talk directly to an agent during working hours.',
            onTap: () => _open(context, _phoneUri),
          ),
          _SupportTile(
            icon: Icons.mail_outline_rounded,
            title: 'Email us',
            subtitle: 'Send screenshots/details and we will get back to you.',
            onTap: () => _open(context, _emailUri),
          ),
          const SizedBox(height: 18),
          const Text(
            'Available Mon-Sat, 10:00 AM - 7:00 PM.',
            textAlign: TextAlign.center,
          ),
        ],
      ),
    );
  }

  Future<void> _open(BuildContext context, Uri uri) async {
    final ok = await launchUrl(uri, mode: LaunchMode.externalApplication);
    if (ok || !context.mounted) return;
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(
        const SnackBar(content: Text('Could not open this action right now.')),
      );
  }
}

class _SupportTile extends StatelessWidget {
  const _SupportTile({
    required this.icon,
    required this.title,
    required this.subtitle,
    required this.onTap,
  });

  final IconData icon;
  final String title;
  final String subtitle;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Container(
      margin: const EdgeInsets.only(bottom: 10),
      decoration: BoxDecoration(
        border: Border.all(color: theme.dividerColor),
        borderRadius: BorderRadius.circular(14),
      ),
      child: ListTile(
        onTap: onTap,
        leading: Icon(icon, color: const Color(0xFF1A73E8)),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w700)),
        subtitle: Text(subtitle),
        trailing: const Icon(Icons.chevron_right_rounded),
      ),
    );
  }
}
