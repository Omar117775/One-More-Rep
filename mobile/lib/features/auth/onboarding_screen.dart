import 'package:flutter/material.dart';

import '../../components/language_toggle_button.dart';
import '../../components/buttons.dart';
import '../../components/ember_backdrop.dart';
import '../../core/formatters.dart';
import '../../design/app_icons.dart';
import '../../design/brand/spartan_emblem.dart';
import '../../design/motion/app_motion.dart';
import '../../design/tokens.dart';
import '../../localization/app_strings.dart';
import '../../localization/onboarding_strings.dart';
import '../onboarding/onboarding_painters.dart';

/// Seven-screen onboarding: Welcome, Train With a Coach, Independent Workout
/// Plans, Exercise Tracking & Performance Progress, Nutrition Planning, Chat
/// with Spartan AI and Your Personal Fitness Journey.
///
/// Each screen has an original code-drawn illustration, a heading, a short
/// description and a progress indicator, with Previous (from screen 2), Next,
/// Skip and, on the last screen, Get Started. [onFinish] runs for both Skip
/// and Get Started: the caller records completion and decides what follows
/// (see `AuthGate`). Finishing onboarding is NOT account activation.
class OnboardingScreen extends StatefulWidget {
  const OnboardingScreen({required this.onFinish, super.key});

  final VoidCallback onFinish;

  @override
  State<OnboardingScreen> createState() => _OnboardingScreenState();
}

class _OnboardingScreenState extends State<OnboardingScreen> {
  final _pageController = PageController();
  int _currentPage = 0;

  static const int _slideCount = OnboardingIllustrationPainter.sceneCount;

  @override
  void dispose() {
    _pageController.dispose();
    super.dispose();
  }

  void _goTo(int page) {
    final duration = AppMotion.resolve(context, AppDurations.medium);
    if (duration == Duration.zero) {
      _pageController.jumpToPage(page);
    } else {
      _pageController.animateToPage(
        page,
        duration: duration,
        curve: AppMotion.easeOutCubic,
      );
    }
  }

  void _next() {
    if (_currentPage < _slideCount - 1) {
      _goTo(_currentPage + 1);
    } else {
      widget.onFinish();
    }
  }

  void _previous() {
    if (_currentPage > 0) _goTo(_currentPage - 1);
  }

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);
    final locale = strings.localeName;
    final isFirst = _currentPage == 0;
    final isLast = _currentPage == _slideCount - 1;
    String stepText(int n) => strings.onbStepOf
        .replaceAll('{n}', formatInteger(n, locale: locale))
        .replaceAll('{total}', formatInteger(_slideCount, locale: locale));

    return Scaffold(
      body: OmrEmberBackdrop(
        child: SafeArea(
          child: Center(
            child: ConstrainedBox(
              constraints: BoxConstraints(
                maxWidth: AppBreakpoints.contentMax * 1.5,
              ),
              child: Column(
                children: [
                  Padding(
                    padding: const EdgeInsetsDirectional.only(
                      start: AppSpacing.lg,
                      end: AppSpacing.sm,
                      top: AppSpacing.sm,
                    ),
                    child: Row(
                      mainAxisAlignment: MainAxisAlignment.spaceBetween,
                      children: [
                        const ExcludeSemantics(
                          child: SpartanEmblem(size: 40, emphasis: 1.0),
                        ),
                        // Scales down only when the row is too narrow (320 dp at
                        // large text); normal widths render at full size.
                        Flexible(
                          child: FittedBox(
                            fit: BoxFit.scaleDown,
                            alignment: AlignmentDirectional.centerEnd,
                            child: Row(
                              mainAxisSize: MainAxisSize.min,
                              children: [
                                const LanguageToggleButton(),
                                Visibility(
                                  visible: !isLast,
                                  maintainSize: true,
                                  maintainAnimation: true,
                                  maintainState: true,
                                  child: OmrButton(
                                    key: const Key('onboarding-skip'),
                                    label: strings.onboardingSkip,
                                    variant: OmrButtonVariant.ghost,
                                    expand: false,
                                    onPressed: widget.onFinish,
                                  ),
                                ),
                              ],
                            ),
                          ),
                        ),
                      ],
                    ),
                  ),
                  Expanded(
                    child: PageView.builder(
                      controller: _pageController,
                      itemCount: _slideCount,
                      onPageChanged: (page) =>
                          setState(() => _currentPage = page),
                      itemBuilder: (context, index) => _OnboardingSlide(
                        index: index,
                        title: strings.onbTitle(index),
                        description: strings.onbDescription(index),
                        illustrationLabel: strings.onbIllustration(index),
                      ),
                    ),
                  ),
                  Padding(
                    padding: const EdgeInsets.fromLTRB(
                      AppSpacing.lg,
                      AppSpacing.sm,
                      AppSpacing.lg,
                      AppSpacing.lg,
                    ),
                    child: Column(
                      mainAxisSize: MainAxisSize.min,
                      crossAxisAlignment: CrossAxisAlignment.stretch,
                      children: [
                        Semantics(
                          container: true,
                          label: stepText(_currentPage + 1),
                          excludeSemantics: true,
                          child: Row(
                            key: const Key('onboarding-progress'),
                            children: [
                              for (var i = 0; i < _slideCount; i++) ...[
                                if (i > 0) const SizedBox(width: AppSpacing.xs),
                                Expanded(
                                  child: _ProgressSegment(
                                    state: i < _currentPage
                                        ? _SegmentState.done
                                        : i == _currentPage
                                        ? _SegmentState.current
                                        : _SegmentState.pending,
                                  ),
                                ),
                              ],
                            ],
                          ),
                        ),
                        const SizedBox(height: AppSpacing.xs),
                        ExcludeSemantics(
                          child: Text(
                            stepText(_currentPage + 1),
                            textAlign: TextAlign.center,
                            style: AppText.caption,
                          ),
                        ),
                        const SizedBox(height: AppSpacing.md),
                        Row(
                          children: [
                            if (!isFirst) ...[
                              Expanded(
                                child: OmrButton(
                                  key: const Key('onboarding-previous'),
                                  label: strings.onbPrevious,
                                  variant: OmrButtonVariant.secondary,
                                  // AppIcons arrows set matchTextDirection, so they
                                  // mirror in RTL on their own; swapping them here
                                  // as well flipped them back (device QA 2026-11-22).
                                  icon: AppIcons.arrowBack,
                                  onPressed: _previous,
                                ),
                              ),
                              const SizedBox(width: AppSpacing.md),
                            ],
                            // Equal widths: at 2:1 the "Previous" label was
                            // truncated on a 411 dp phone (QA D1, 2026-11-11).
                            Expanded(
                              child: OmrButton(
                                key: const Key('onboarding-next'),
                                label: isLast
                                    ? strings.onbGetStarted
                                    : strings.onboardingNext,
                                icon: isLast ? null : AppIcons.arrowForward,
                                onPressed: _next,
                              ),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

enum _SegmentState { done, current, pending }

class _ProgressSegment extends StatelessWidget {
  const _ProgressSegment({required this.state});

  final _SegmentState state;

  @override
  Widget build(BuildContext context) {
    return AnimatedContainer(
      duration: AppMotion.resolve(context, AppDurations.fast),
      height: AppNav.indicatorThickness,
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(AppRadii.xs),
        color: switch (state) {
          _SegmentState.current => AppColors.gold,
          _SegmentState.done => AppColors.silverMid,
          _SegmentState.pending => AppColors.border,
        },
      ),
    );
  }
}

/// One onboarding page. Stacks illustration over text on narrow/portrait
/// screens and places them side by side on wide landscape ones; scrolls when
/// the content (large text, small screens) does not fit.
class _OnboardingSlide extends StatelessWidget {
  const _OnboardingSlide({
    required this.index,
    required this.title,
    required this.description,
    required this.illustrationLabel,
  });

  final int index;
  final String title;
  final String description;
  final String illustrationLabel;

  @override
  Widget build(BuildContext context) {
    final text = Column(
      mainAxisSize: MainAxisSize.min,
      crossAxisAlignment: CrossAxisAlignment.center,
      children: [
        Semantics(
          header: true,
          child: Text(
            title,
            textAlign: TextAlign.center,
            style: AppText.display.copyWith(
              fontSize: AppFontSizes.headline,
              height: 1.1,
            ),
          ),
        ),
        const SizedBox(height: AppSpacing.md),
        Text(
          description,
          textAlign: TextAlign.center,
          style: AppText.body.copyWith(color: AppColors.silverMid, height: 1.5),
        ),
      ],
    );

    return LayoutBuilder(
      builder: (context, constraints) {
        final wide =
            constraints.maxWidth >= AppBreakpoints.shell &&
            constraints.maxWidth > constraints.maxHeight * 1.2;
        final illustration = Semantics(
          label: illustrationLabel,
          image: true,
          excludeSemantics: true,
          child: _Illustration(index: index),
        );
        return SingleChildScrollView(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
          child: ConstrainedBox(
            constraints: BoxConstraints(minHeight: constraints.maxHeight),
            child: Center(
              child: wide
                  ? Row(
                      children: [
                        Expanded(
                          child: AspectRatio(
                            aspectRatio: 4 / 3,
                            child: illustration,
                          ),
                        ),
                        const SizedBox(width: AppSpacing.xl),
                        Expanded(child: text),
                      ],
                    )
                  : Column(
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        SizedBox(
                          height: (constraints.maxHeight * 0.44).clamp(
                            120.0,
                            constraints.maxWidth * 0.75,
                          ),
                          width: double.infinity,
                          child: illustration,
                        ),
                        const SizedBox(height: AppSpacing.lg),
                        text,
                      ],
                    ),
            ),
          ),
        );
      },
    );
  }
}

/// The scene drawn in code; plays a short entrance unless reduced motion is
/// requested, in which case the final frame is shown immediately.
class _Illustration extends StatefulWidget {
  const _Illustration({required this.index});

  final int index;

  @override
  State<_Illustration> createState() => _IllustrationState();
}

class _IllustrationState extends State<_Illustration>
    with SingleTickerProviderStateMixin {
  late final AnimationController _controller;
  bool _started = false;

  @override
  void initState() {
    super.initState();
    _controller = AnimationController(vsync: this, duration: AppMotion.slow);
  }

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_started) return;
    _started = true;
    if (AppMotion.reduced(context)) {
      _controller.value = 1;
    } else {
      _controller.forward();
    }
  }

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return AnimatedBuilder(
      animation: _controller,
      builder: (context, _) => CustomPaint(
        painter: OnboardingIllustrationPainter(
          widget.index,
          progress: _controller.value,
        ),
        child: const SizedBox.expand(),
      ),
    );
  }
}
