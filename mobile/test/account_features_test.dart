import 'dart:convert';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:mobile/app.dart';
import 'package:mobile/components/buttons.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/app_scope.dart';
import 'package:mobile/core/device_timezone.dart';
import 'package:mobile/core/legal_links.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/data/models/user.dart';
import 'package:mobile/data/repositories/auth_repository.dart';
import 'package:mobile/design/app_theme.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_widgets.dart';
import 'package:mobile/features/profile/delete_account_screen.dart';
import 'package:mobile/features/settings/legal_section.dart';
import 'package:mobile/features/settings/settings_screen.dart';
import 'package:mobile/localization/account_strings.dart';
import 'package:mobile/localization/activation_strings.dart';
import 'package:mobile/localization/app_strings.dart';
import 'package:mobile/localization/offline_strings.dart';
import 'package:mobile/core/offline/outbox.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'fake_ai_repository.dart';
import 'fake_auth_repository.dart';
import 'fakes.dart';

final en = AppStrings.english;
final ar = AppStrings.arabic;

class _FakeTimezone implements DeviceTimezoneProvider {
  _FakeTimezone(this.id);
  final String? id;
  @override
  Future<String?> localTimezone() async => id;
}

ApiException _server(
  int status, {
  String? code,
  Map<String, List<String>>? fields,
}) => ApiException.server(
  message: 'raw server text',
  statusCode: status,
  code: code,
  fieldErrors: fields ?? const {},
);

AppController _controller({
  FakeAuthRepository? auth,
  bool signedIn = true,
  DeviceTimezoneProvider? timezone,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    httpClient: MockClient((_) async => http.Response('{}', 404)),
    tokenStore: MemoryTokenStore(),
    auth: auth ?? FakeAuthRepository(),
    train: FakeTrainRepository(),
    analytics: FakeAnalyticsRepository(),
    cardio: FakeCardioRepository(),
    progress: FakeProgressRepository(),
    ai: FakeAiRepository(),
    deviceTimezone: timezone,
  );
  if (signedIn) {
    controller.api.authToken = 'test-token';
    controller.user = const User(
      id: 7,
      name: 'Leonidas',
      email: 'a@b.co',
      roles: ['trainee'],
      emailVerified: true,
    );
  }
  return controller;
}

Widget _harness(AppController controller, Widget home) => AppScope(
  controller: controller,
  child: ListenableBuilder(
    listenable: controller,
    builder: (context, _) => MaterialApp(
      theme: buildAppTheme(),
      locale: controller.locale,
      home: Directionality(
        textDirection: controller.isArabic
            ? TextDirection.rtl
            : TextDirection.ltr,
        child: AppStringsScope(strings: controller.strings, child: home),
      ),
    ),
  ),
);

Future<void> _pumpApp(WidgetTester tester, AppController controller) async {
  tester.view.physicalSize = const Size(390, 1400);
  tester.view.devicePixelRatio = 1.0;
  addTearDown(tester.view.resetPhysicalSize);
  addTearDown(tester.view.resetDevicePixelRatio);
  await tester.pumpWidget(OneMoreRepApp(controller: controller));
  await tester.pump(const Duration(milliseconds: 120));
  await tester.pump(const Duration(milliseconds: 700));
}

Future<void> _openDelete(WidgetTester tester) async {
  final nav = tester.state<NavigatorState>(find.byType(Navigator).first);
  nav.push(
    MaterialPageRoute<void>(builder: (_) => const DeleteAccountScreen()),
  );
  await tester.pumpAndSettle();
}

OmrButton _button(WidgetTester tester, String label) =>
    tester.widget<OmrButton>(find.widgetWithText(OmrButton, label));

/// Fills the form and confirms through the final dialog.
Future<void> _submitDelete(WidgetTester tester, {String password = 'x'}) async {
  await tester.enterText(
    find.byKey(const ValueKey('delete-password')),
    password,
  );
  await tester.tap(find.byKey(const ValueKey('delete-confirm')));
  await tester.pump();
  await tester.tap(find.widgetWithText(OmrButton, en.deleteAccountButton));
  await tester.pumpAndSettle();
  await tester.tap(
    find.descendant(
      of: find.byType(AlertDialog),
      matching: find.text(en.deleteAccountButton),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  setUpAll(() async {
    await initializeDateFormatting('en');
    await initializeDateFormatting('ar');
  });
  setUp(() => SharedPreferences.setMockInitialValues({}));

  group('account deletion', () {
    testWidgets('button needs password and confirmation; success signs out '
        'with a deleted notice (not session expired)', (tester) async {
      final auth = FakeAuthRepository();
      final controller = _controller(auth: auth);
      await _pumpApp(tester, controller);
      await _openDelete(tester);

      expect(_button(tester, en.deleteAccountButton).onPressed, isNull);
      await tester.enterText(
        find.byKey(const ValueKey('delete-password')),
        'Secret-pass-1',
      );
      await tester.pump();
      expect(_button(tester, en.deleteAccountButton).onPressed, isNull);
      await tester.tap(find.byKey(const ValueKey('delete-confirm')));
      await tester.pump();
      expect(_button(tester, en.deleteAccountButton).onPressed, isNotNull);

      await tester.tap(find.widgetWithText(OmrButton, en.deleteAccountButton));
      await tester.pumpAndSettle();
      // Final confirmation dialog first: nothing sent yet.
      expect(find.text(en.deleteAccountDialogTitle), findsOneWidget);
      expect(auth.deleteCalls, 0);
      await tester.tap(
        find.descendant(
          of: find.byType(AlertDialog),
          matching: find.text(en.deleteAccountButton),
        ),
      );
      await tester.pumpAndSettle();

      expect(auth.deletedWithPassword, 'Secret-pass-1');
      expect(controller.isSignedIn, isFalse);
      expect(controller.api.hasToken, isFalse);
      expect(controller.sessionExpired, isFalse);
      expect(
        find.byKey(const ValueKey('account-deleted-notice')),
        findsOneWidget,
      );
      expect(find.text(en.accountDeletedNotice), findsOneWidget);
      expect(find.text(en.sessionExpiredMessage), findsNothing);
    });

    final cases = <String, (ApiException, String)>{
      'wrong password': (
        _server(
          422,
          fields: {
            'password': ['bad'],
          },
        ),
        en.deleteErrPassword,
      ),
      'confirm missing': (
        _server(
          422,
          fields: {
            'confirm': ['bad'],
          },
        ),
        en.deleteErrConfirm,
      ),
      'active relationship': (
        _server(409, code: 'account_deletion_blocked_relationship'),
        en.deleteErrRelationship,
      ),
      'pending payment': (
        _server(409, code: 'account_deletion_blocked_pending_payment'),
        en.deleteErrPendingPayment,
      ),
      'forbidden': (
        _server(403, code: 'account_deletion_forbidden'),
        en.deleteErrForbidden,
      ),
      'rate limited': (_server(429), en.deleteErrRateLimited),
      'unknown 500': (_server(500), en.deleteErrGeneric),
    };
    for (final entry in cases.entries) {
      testWidgets('maps ${entry.key} to localized text and stays signed in', (
        tester,
      ) async {
        final auth = FakeAuthRepository()..deleteError = entry.value.$1;
        final controller = _controller(auth: auth);
        await _pumpApp(tester, controller);
        await _openDelete(tester);
        await _submitDelete(tester);

        expect(find.text(entry.value.$2), findsOneWidget);
        expect(find.text('raw server text'), findsNothing);
        expect(controller.isSignedIn, isTrue);
      });
    }

    testWidgets('network failure uses the localized network message', (
      tester,
    ) async {
      final auth = FakeAuthRepository()
        ..deleteError = ApiException.failure(NetworkFailureKind.noNetwork);
      final controller = _controller(auth: auth);
      await _pumpApp(tester, controller);
      await _openDelete(tester);
      await _submitDelete(tester);
      expect(find.byKey(const ValueKey('delete-error')), findsOneWidget);
      expect(
        find.text(networkFailureMessages[NetworkFailureKind.noNetwork]!),
        findsOneWidget,
      );
      expect(controller.isSignedIn, isTrue);
    });

    testWidgets('Arabic renders RTL without overflow', (tester) async {
      final controller = _controller()..setLocale(const Locale('ar'));
      tester.view.physicalSize = const Size(320, 700);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await tester.pumpWidget(
        _harness(controller, const DeleteAccountScreen()),
      );
      await tester.pumpAndSettle();
      expect(find.text(ar.deleteAccountIntro), findsOneWidget);
      expect(find.text(ar.deleteAccountKeptBody), findsOneWidget);
      expect(tester.takeException(), isNull);
      expect(
        Directionality.of(tester.element(find.byType(DeleteAccountScreen))),
        TextDirection.rtl,
      );
    });

    test(
      'repository posts password and confirm:true to the contract path',
      () async {
        http.Request? sent;
        final api = ApiClient(
          client: MockClient((request) async {
            sent = request;
            return http.Response(
              jsonEncode({'message': 'ok', 'code': 'account_deleted'}),
              200,
            );
          }),
        )..authToken = 't';
        await ApiAuthRepository(api).deleteAccount(password: 'pw');
        expect(sent!.method, 'POST');
        expect(sent!.url.path.endsWith('/auth/account/delete'), isTrue);
        expect(jsonDecode(sent!.body), {'password': 'pw', 'confirm': true});
        expect(sent!.headers['Authorization'], 'Bearer t');
      },
    );
  });

  group('legal links', () {
    late List<Uri> launched;
    late bool launchResult;
    setUp(() {
      launched = [];
      launchResult = true;
      externalUrlLauncher = (uri) async {
        launched.add(uri);
        return launchResult;
      };
    });

    testWidgets('empty URLs show disabled rows with a caption', (tester) async {
      final controller = _controller();
      await tester.pumpWidget(
        _harness(
          controller,
          const Scaffold(
            body: LegalSection(privacyUrl: '', termsUrl: ''),
          ),
        ),
      );
      expect(find.text(en.legalUnavailable), findsNWidgets(2));
      await tester.tap(find.text(en.legalPrivacyRow));
      await tester.pump();
      expect(launched, isEmpty);
    });

    testWidgets('https URL opens externally; failure copies the link', (
      tester,
    ) async {
      String? clipboard;
      tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        (call) async {
          if (call.method == 'Clipboard.setData') {
            clipboard = (call.arguments as Map)['text'] as String?;
          }
          return null;
        },
      );
      addTearDown(
        () => tester.binding.defaultBinaryMessenger.setMockMethodCallHandler(
          SystemChannels.platform,
          null,
        ),
      );
      final controller = _controller();
      await tester.pumpWidget(
        _harness(
          controller,
          const Scaffold(
            body: LegalSection(
              privacyUrl: 'https://example.com/privacy',
              termsUrl: 'http://example.com/terms',
            ),
          ),
        ),
      );
      await tester.tap(find.text(en.legalPrivacyRow));
      await tester.pump();
      expect(launched.single.toString(), 'https://example.com/privacy');
      expect(clipboard, isNull);

      launchResult = false;
      await tester.tap(find.text(en.legalPrivacyRow));
      await tester.pump();
      expect(clipboard, 'https://example.com/privacy');
      expect(find.text(en.linkCopied), findsOneWidget);

      // Non-https is never launched (copy fallback only).
      launched.clear();
      launchResult = true;
      await tester.tap(find.text(en.legalTermsRow));
      await tester.pump();
      expect(launched, isEmpty);
      expect(clipboard, 'http://example.com/terms');
    });
  });

  group('AI meal preview', () {
    Widget host(AppController c, ParsedPreview p) =>
        _harness(c, Scaffold(body: FoodPreviewChips(preview: p)));

    testWidgets('shows calculated values with the source label, omits nulls', (
      tester,
    ) async {
      final c = _controller();
      await tester.pumpWidget(
        host(
          c,
          ParsedPreview.fromJson({
            'kcal': 265,
            'protein_g': 9,
            'carbs_g': null,
            'fat_g': 3.2,
          }),
        ),
      );
      expect(find.textContaining('265'), findsOneWidget);
      expect(
        find.textContaining('${en.nutritionProteinShort} '),
        findsOneWidget,
      );
      expect(find.textContaining('${en.nutritionCarbsShort} '), findsNothing);
      expect(find.text(en.foodPreviewSource), findsOneWidget);
    });

    testWidgets('shows nothing when every value is null; Arabic label', (
      tester,
    ) async {
      final c = _controller();
      await tester.pumpWidget(host(c, ParsedPreview.fromJson({'kcal': null})));
      expect(find.byKey(const ValueKey('food-preview')), findsNothing);
      c.setLocale(const Locale('ar'));
      await tester.pumpWidget(host(c, ParsedPreview.fromJson({'kcal': 120})));
      await tester.pump();
      expect(find.text(ar.foodPreviewSource), findsOneWidget);
    });

    test('a null preview stays null in the parsed item', () {
      final item = ParsedItem.fromJson({
        'line_id': 'a',
        'food_text': 'rice',
        'needs': ['quantity'],
        'preview': null,
      });
      expect(item.preview, isNull);
    });
  });

  group('registration timezone', () {
    Future<void> register(WidgetTester tester, AppController c) async {
      tester.view.physicalSize = const Size(390, 1400);
      tester.view.devicePixelRatio = 1.0;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);
      await c.completeOnboarding();
      await tester.pumpWidget(OneMoreRepApp(controller: c));
      await tester.pump(const Duration(milliseconds: 1500));
      await tester.tap(find.text(c.strings.splashCta));
      await tester.pumpAndSettle();
      await tester.ensureVisible(
        find.text(c.strings.registerCreateAccount).first,
      );
      await tester.tap(find.text(c.strings.registerCreateAccount).first);
      await tester.pumpAndSettle();
      await tester.enterText(
        find.byKey(const ValueKey('register-name')),
        'Leo',
      );
      await tester.enterText(
        find.byKey(const ValueKey('register-email')),
        'leo@example.com',
      );
      await tester.enterText(
        find.byKey(const ValueKey('register-password')),
        'Strong-pass-123',
      );
      await tester.enterText(
        find.byKey(const ValueKey('register-confirm')),
        'Strong-pass-123',
      );
      await tester.tap(find.byKey(const ValueKey('register-terms')));
      await tester.pump();
      await tester.tap(find.text(c.strings.registerCreateAccount));
      await tester.pumpAndSettle();
    }

    testWidgets('sends the device IANA id', (tester) async {
      final auth = FakeAuthRepository();
      final c = _controller(
        auth: auth,
        signedIn: false,
        timezone: _FakeTimezone('Pacific/Auckland'),
      );
      await register(tester, c);
      expect(auth.lastRegister!['timezone'], 'Pacific/Auckland');
    });

    testWidgets('omits the field when the id is unavailable', (tester) async {
      final auth = FakeAuthRepository();
      final c = _controller(
        auth: auth,
        signedIn: false,
        timezone: _FakeTimezone(null),
      );
      await register(tester, c);
      expect(auth.lastRegister!['timezone'], isNull);
    });

    test('repository leaves timezone out of the body when null', () async {
      http.Request? sent;
      final api = ApiClient(
        client: MockClient((request) async {
          sent = request;
          return http.Response(
            jsonEncode({
              'data': {
                'token': 't',
                'token_type': 'Bearer',
                'user': {'id': 1, 'name': 'a', 'email': 'a@b.co'},
              },
            }),
            201,
          );
        }),
      );
      await ApiAuthRepository(api).register(
        name: 'a',
        email: 'a@b.co',
        password: 'p',
        passwordConfirmation: 'p',
        locale: 'en',
        acceptTerms: true,
      );
      expect((jsonDecode(sent!.body) as Map).containsKey('timezone'), isFalse);
    });
  });

  group('G47/G48 small screen and large text', () {
    for (final arabic in [false, true]) {
      for (final entry in <String, Widget>{
        'delete account': const DeleteAccountScreen(),
        'settings': const SettingsScreen(),
      }.entries) {
        testWidgets('${entry.key} at 320dp x1.3 (${arabic ? 'AR' : 'EN'}) '
            'renders without overflow', (tester) async {
          tester.view.physicalSize = const Size(320, 640);
          tester.view.devicePixelRatio = 1.0;
          tester.platformDispatcher.textScaleFactorTestValue = 1.3;
          addTearDown(tester.view.resetPhysicalSize);
          addTearDown(tester.view.resetDevicePixelRatio);
          addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);
          final controller = _controller();
          if (arabic) controller.setLocale(const Locale('ar'));
          await tester.pumpWidget(_harness(controller, entry.value));
          await tester.pump(const Duration(milliseconds: 500));
          expect(tester.takeException(), isNull);
          // Scroll through the whole screen: overflow on any part fails.
          final scrollable = find.byType(Scrollable).first;
          for (var i = 0; i < 6; i++) {
            await tester.drag(scrollable, const Offset(0, -300));
            await tester.pump();
            expect(tester.takeException(), isNull);
          }
        });
      }
    }
  });

  testWidgets('sign-out with unsynced entries explains them in the dialog', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 1400);
    tester.view.devicePixelRatio = 1.0;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    final controller = _controller();
    await tester.runAsync(() async {
      await controller.outbox.enqueue(
        userId: 7,
        method: 'POST',
        path: '/trainee/sessions',
        body: {'client_session_id': 'k'},
        kind: OutboxKind.sessionCreate,
      );
      await controller.sync.userChanged();
    });
    expect(controller.sync.unsyncedCount, 1);
    await tester.pumpWidget(_harness(controller, const SettingsScreen()));
    await tester.pump(const Duration(milliseconds: 500));
    final en = AppStrings.english;
    await tester.ensureVisible(find.text(en.signOut).last);
    await tester.tap(find.text(en.signOut).last);
    await tester.pumpAndSettle();
    final offline = OfflineStrings.english;
    // Shown together: the explanation, the discard and the keep actions.
    expect(find.text(offline.signOutUnsynced(1, '1')), findsOneWidget);
    expect(find.byKey(const ValueKey('sign-out-discard')), findsOneWidget);
    expect(find.text(offline.signOutKeep), findsOneWidget);
  });
}
