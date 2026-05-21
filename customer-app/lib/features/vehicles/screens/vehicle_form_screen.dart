import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/api/api_exception.dart';
import '../../auth/widgets/auth_text_field.dart';
import '../../auth/widgets/primary_button.dart';
import '../data/vehicles_repository.dart';
import '../models/vehicle.dart';

class VehicleFormScreen extends ConsumerStatefulWidget {
  const VehicleFormScreen({super.key, this.vehicleId});

  /// When provided the screen loads that vehicle and runs in edit mode.
  final String? vehicleId;

  @override
  ConsumerState<VehicleFormScreen> createState() => _VehicleFormScreenState();
}

class _VehicleFormScreenState extends ConsumerState<VehicleFormScreen> {
  final _formKey = GlobalKey<FormState>();
  final _plate = TextEditingController();
  final _make = TextEditingController();
  final _color = TextEditingController();
  String? _category;

  bool _loading = false;
  bool _bootstrapping = false;
  String? _bootstrapError;

  bool get _isEdit => widget.vehicleId != null;

  @override
  void initState() {
    super.initState();
    if (_isEdit) _loadInitial();
  }

  Future<void> _loadInitial() async {
    setState(() => _bootstrapping = true);
    try {
      final list = await ref.read(vehiclesRepositoryProvider).list();
      final v = list.firstWhere(
        (x) => x.id == widget.vehicleId,
        orElse: () => throw const _NotFound(),
      );
      _plate.text = v.plateNumber;
      _make.text = v.make;
      _color.text = v.color;
      _category = vehicleCategories.contains(v.category) ? v.category : null;
    } on _NotFound {
      _bootstrapError = 'This vehicle no longer exists.';
    } on ApiException catch (e) {
      _bootstrapError = e.message;
    } catch (_) {
      _bootstrapError = 'Could not load this vehicle.';
    } finally {
      if (mounted) setState(() => _bootstrapping = false);
    }
  }

  @override
  void dispose() {
    _plate.dispose();
    _make.dispose();
    _color.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_formKey.currentState!.validate()) return;
    if (_category == null) {
      _snack('Pick a category.');
      return;
    }
    setState(() => _loading = true);
    try {
      final repo = ref.read(vehiclesRepositoryProvider);
      if (_isEdit) {
        await repo.update(
          id: widget.vehicleId!,
          plateNumber: _plate.text.trim().toUpperCase(),
          make: _make.text.trim(),
          category: _category!,
          color: _color.text.trim(),
        );
      } else {
        await repo.create(
          plateNumber: _plate.text.trim().toUpperCase(),
          make: _make.text.trim(),
          category: _category!,
          color: _color.text.trim(),
        );
      }
      ref.invalidate(vehiclesProvider);
      if (!mounted) return;
      _snack(_isEdit ? 'Vehicle updated.' : 'Vehicle added.');
      context.pop();
    } on ApiException catch (e) {
      if (e.fieldErrors != null) {
        _snack(e.message);
      } else {
        _snack(e.message);
      }
    } catch (_) {
      _snack('Something went wrong. Please try again.');
    } finally {
      if (mounted) setState(() => _loading = false);
    }
  }

  void _snack(String msg) {
    ScaffoldMessenger.of(context)
      ..hideCurrentSnackBar()
      ..showSnackBar(SnackBar(content: Text(msg)));
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(_isEdit ? 'Edit vehicle' : 'Add vehicle'),
      ),
      body: _bootstrapping
          ? const Center(child: CircularProgressIndicator())
          : _bootstrapError != null
              ? _buildBootstrapError(context)
              : _buildForm(context),
    );
  }

  Widget _buildBootstrapError(BuildContext context) {
    final theme = Theme.of(context);
    return Padding(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisAlignment: MainAxisAlignment.center,
        children: [
          Icon(
            Icons.error_outline_rounded,
            size: 56,
            color: theme.colorScheme.onSurface.withValues(alpha: 0.4),
          ),
          const SizedBox(height: 10),
          Text(
            _bootstrapError ?? 'Could not load this vehicle.',
            textAlign: TextAlign.center,
            style: theme.textTheme.bodyMedium,
          ),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: () => context.pop(),
            child: const Text('Go back'),
          ),
        ],
      ),
    );
  }

  Widget _buildForm(BuildContext context) {
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(20, 20, 20, 32),
      child: Form(
        key: _formKey,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            AuthTextField(
              controller: _plate,
              label: 'Registration No',
              hint: 'e.g. ABC-123',
              textInputAction: TextInputAction.next,
              prefixIcon: Icons.confirmation_number_outlined,
              validator: (v) {
                final t = v?.trim() ?? '';
                if (t.length < 2) return 'Enter a valid registration number.';
                if (t.length > 30) return 'Too long.';
                return null;
              },
            ),
            const SizedBox(height: 14),
            AuthTextField(
              controller: _make,
              label: 'Make',
              hint: 'e.g. Honda, Toyota, Suzuki',
              textInputAction: TextInputAction.next,
              prefixIcon: Icons.precision_manufacturing_outlined,
              validator: (v) {
                final t = v?.trim() ?? '';
                if (t.isEmpty) return 'Make is required.';
                if (t.length > 80) return 'Too long.';
                return null;
              },
            ),
            const SizedBox(height: 14),
            _CategoryDropdown(
              value: _category,
              onChanged: (v) => setState(() => _category = v),
            ),
            const SizedBox(height: 14),
            AuthTextField(
              controller: _color,
              label: 'Color',
              hint: 'e.g. White, Black, Silver',
              textInputAction: TextInputAction.done,
              prefixIcon: Icons.palette_outlined,
              validator: (v) {
                final t = v?.trim() ?? '';
                if (t.isEmpty) return 'Color is required.';
                if (t.length > 50) return 'Too long.';
                return null;
              },
            ),
            const SizedBox(height: 26),
            PrimaryButton(
              label: _isEdit ? 'Save changes' : 'Add vehicle',
              loading: _loading,
              onPressed: _submit,
            ),
          ],
        ),
      ),
    );
  }
}

class _CategoryDropdown extends StatelessWidget {
  const _CategoryDropdown({required this.value, required this.onChanged});

  final String? value;
  final ValueChanged<String?> onChanged;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Padding(
          padding: const EdgeInsets.only(left: 4, bottom: 6),
          child: Text(
            'Category',
            style: theme.textTheme.labelLarge
                ?.copyWith(fontWeight: FontWeight.w600),
          ),
        ),
        DropdownButtonFormField<String>(
          initialValue: value,
          isExpanded: true,
          decoration: const InputDecoration(
            hintText: 'Pick a category',
            prefixIcon: Icon(Icons.category_outlined),
          ),
          items: [
            for (final c in vehicleCategories)
              DropdownMenuItem(
                value: c,
                child: Row(
                  children: [
                    Icon(iconForCategory(c), size: 18),
                    const SizedBox(width: 8),
                    Text(c),
                  ],
                ),
              ),
          ],
          onChanged: onChanged,
          validator: (v) => (v == null || v.isEmpty)
              ? 'Pick a category.'
              : null,
        ),
      ],
    );
  }
}

class _NotFound implements Exception {
  const _NotFound();
}
