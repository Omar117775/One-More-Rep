import 'package:flutter/material.dart';

import '../../data/contract/plan_codes_contract.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/plan_strings.dart';
import 'plan_activation_section.dart';
import 'plan_widgets.dart';

/// Plans flow for an ACTIVATED account (Profile > Subscription > Renew /
/// extend, and the feature-required panel): plans list, then the chosen plan
/// with payment instructions and code entry. Pops with `true` when a code was
/// redeemed so the caller can refresh the subscription.
class PlansScreen extends StatefulWidget {
  const PlansScreen({this.loader, super.key});

  /// Test hook; defaults to the app's activation repository.
  final Future<List<ActivationPlan>> Function()? loader;

  @override
  State<PlansScreen> createState() => _PlansScreenState();
}

class _PlansScreenState extends State<PlansScreen> {
  ActivationPlan? _selected;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final selected = _selected;
    return Scaffold(
      appBar: AppBar(title: Text(strings.planChooseTitle)),
      body: Center(
        child: ConstrainedBox(
          constraints: const BoxConstraints(
            maxWidth: AppBreakpoints.contentMax,
          ),
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(AppSpacing.lg),
            child: selected == null
                ? PlansList(
                    loader: widget.loader,
                    onChoose: (plan) => setState(() => _selected = plan),
                  )
                : PlanActivationSection(
                    key: ValueKey('plan-section-${selected.id}'),
                    plan: selected,
                    celebrate: false,
                    onBack: () => setState(() => _selected = null),
                    onDone: () => Navigator.of(context).pop(true),
                  ),
          ),
        ),
      ),
    );
  }
}
