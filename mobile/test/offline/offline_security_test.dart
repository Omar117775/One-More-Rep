import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/app_controller.dart';
import 'package:mobile/core/connectivity_service.dart';
import 'package:mobile/core/offline/offline_store.dart';
import 'package:mobile/core/offline/outbox.dart';
import 'package:mobile/core/offline/response_cache.dart';
import 'package:mobile/core/offline/sync_service.dart';
import 'package:mobile/core/token_store.dart';
import 'package:mobile/core/parsing.dart';
import 'package:mobile/features/food_log/food_log_models.dart';
import 'package:mobile/features/food_log/food_log_repository.dart';
import 'package:mobile/features/food_log/offline_nutrition.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../fakes.dart';

Map<String, dynamic> _me(int id) => {
  'data': {
    'id': id,
    'name': 'User $id',
    'email': 'u$id@example.com',
    'roles': ['trainee'],
  },
};

Map<String, dynamic> _create(String key) => {
  'assignment_id': 1,
  'client_session_id': key,
  'started_at': '2026-12-08T09:00:00Z',
  'sets': <Map<String, dynamic>>[],
};

class _Server {
  bool online = false;
  final posts = <Map<String, dynamic>>[];
  int meId = 8;
  int? forceStatus;

  Future<http.Response> api(http.Request r) async {
    if (!online) throw const SocketException('Network is unreachable');
    final forced = forceStatus;
    if (forced != null) return http.Response('{}', forced);
    if (r.url.path.endsWith('/auth/me')) {
      return http.Response(jsonEncode(_me(meId)), 200);
    }
    if (r.url.path.endsWith('/auth/login')) {
      return http.Response(
        jsonEncode({
          'data': {
            'token': 'tokenLogin',
            'token_type': 'Bearer',
            'user': _me(meId)['data'],
          },
        }),
        200,
      );
    }
    if (r.method == 'POST') {
      posts.add(jsonDecode(r.body) as Map<String, dynamic>);
      return http.Response(
        jsonEncode({
          'data': {'id': 1},
        }),
        201,
      );
    }
    return http.Response('{}', 200);
  }
}

AppController _controller(
  _Server server,
  MemoryOfflineStore store, {
  String? token,
}) {
  final controller = AppController(
    initialLanguageCode: 'en',
    tokenStore: MemoryTokenStore(token),
    train: FakeTrainRepository(),
    baseUrl: 'http://pc.test:8000',
    httpClient: MockClient(server.api),
    connectivity: ConnectivityService(
      client: MockClient((_) async => http.Response('{}', 200)),
      baseUrl: () => 'http://pc.test:8000/api/v1',
    ),
    offlineStore: store,
  );
  controller.api.retryBackoff = Duration.zero;
  addTearDown(controller.dispose);
  return controller;
}

Future<void> _item(Outbox box, Object uid, String key) => box.enqueue(
  userId: uid,
  method: 'POST',
  path: '/trainee/sessions',
  body: _create(key),
  kind: OutboxKind.sessionCreate,
);

void main() {
  setUp(() => SharedPreferences.setMockInitialValues({}));

  test(
    'token of B with an owner record of A: no A data, nothing sent',
    () async {
      final server = _Server();
      final store = MemoryOfflineStore();
      final controller = _controller(server, store, token: 'tokenB');
      // Corrupted state: A's owner record, A's cache and A's queued write.
      await store.write(
        offlineLastUserKey,
        AppController.ownerRecord(7, 'tokenA'),
      );
      await controller.responseCache.write(7, '/auth/me', null, _me(7));
      await _item(controller.outbox, 7, 'a-1');

      // Offline: B's token must not find A's cached profile.
      expect(await controller.tryRestoreSession(), isFalse);
      expect(controller.user, isNull);
      expect(controller.sync.items, isEmpty);

      // Online: B signs in live; A's queue is never sent with B's token.
      server.online = true;
      expect(await controller.tryRestoreSession(), isTrue);
      expect('${controller.user!.id}', '8');
      await controller.sync.flush();
      await Future<void>.delayed(const Duration(milliseconds: 20));
      expect(server.posts, isEmpty);
      expect(await controller.responseCache.read(7, '/auth/me'), isNull);
      expect(
        await controller.outbox.items(7),
        hasLength(1),
        reason: 'A keeps it',
      );
    },
  );

  test(
    'after a fresh sign-in, a cold start offline restores from cache',
    () async {
      final server = _Server()
        ..online = true
        ..meId = 7;
      final store = MemoryOfflineStore();
      final first = _controller(server, store);
      await first.signIn(email: 'u7@example.com', password: 'pw');
      expect(
        await first.responseCache.read(7, '/auth/me'),
        isNotNull,
        reason: '/auth/me of the sign-in is cached for the signed-in user',
      );

      // Next app start, no network: the same stored token restores the user.
      server.online = false;
      final cold = _controller(server, store, token: 'tokenLogin');
      expect(await cold.tryRestoreSession(), isTrue);
      expect('${cold.user!.id}', '7');
    },
  );

  test('cache-served start: nothing is sent until a live /auth/me', () async {
    final server = _Server()..meId = 7;
    final store = MemoryOfflineStore();
    final controller = _controller(server, store, token: 'tokenA');
    await store.write(
      offlineLastUserKey,
      AppController.ownerRecord(7, 'tokenA'),
    );
    await controller.responseCache.write(7, '/auth/me', null, _me(7));
    await _item(controller.outbox, 7, 'mine');

    expect(await controller.tryRestoreSession(), isTrue);
    expect('${controller.user!.id}', '7', reason: 'served from the cache');
    server.online = true;
    await controller.sync.userChanged();
    await controller.sync.flush();
    expect(server.posts, isEmpty, reason: 'not confirmed live yet');

    await controller.refreshUser();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(server.posts.map((p) => p['client_session_id']), ['mine']);
  });

  test('refreshUser with a different live id resets the owner', () async {
    final server = _Server()..meId = 9;
    final store = MemoryOfflineStore();
    final controller = _controller(server, store, token: 'tokenA');
    controller.api.authToken = 'tokenA';
    controller.user = testUser();
    await controller.responseCache.write(7, '/trainee/x', null, {'a': 1});
    await _item(controller.outbox, 7, 'old-owner');
    server.online = true;
    await controller.refreshUser();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect('${controller.user!.id}', '9');
    expect(await controller.responseCache.read(7, '/trainee/x'), isNull);
    expect(server.posts, isEmpty);
    expect(controller.sync.items, isEmpty);
  });

  test('a queued item of another user is refused by the sender', () async {
    final server = _Server();
    final controller = _controller(server, MemoryOfflineStore());
    controller.api.authToken = 'tok';
    controller.user = testUser();
    final foreign = OutboxItem(
      id: 'x',
      userId: '99',
      method: 'POST',
      path: '/trainee/sessions',
      body: _create('k'),
      kind: OutboxKind.sessionCreate,
      createdAt: DateTime.now(),
    );
    expect(() => controller.sync.send(foreign), throwsA(isA<OutboxRefused>()));
    expect(server.posts, isEmpty);
  });

  test('401 sign-out purges the cache and owner, keeps the queue', () async {
    final server = _Server()..online = true;
    final store = MemoryOfflineStore();
    final controller = _controller(server, store);
    controller.api.authToken = 'tok';
    controller.user = testUser();
    await store.write(offlineLastUserKey, AppController.ownerRecord(7, 'tok'));
    await controller.responseCache.write(7, '/trainee/x', null, {'a': 1});
    await _item(controller.outbox, 7, 'keep');
    controller.api.onUnauthorized!();
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(await controller.responseCache.read(7, '/trainee/x'), isNull);
    expect(await store.read(offlineLastUserKey), isNull);
    expect(await controller.outbox.items(7), hasLength(1));
  });

  test('another user signing in deletes every other user cache', () async {
    final store = MemoryOfflineStore();
    final cache = ResponseCache(store);
    await cache.write(7, '/trainee/a', null, {'a': 1});
    await cache.write(8, '/trainee/a', null, {'a': 2});
    await Outbox(store).enqueue(
      userId: 7,
      method: 'POST',
      path: '/trainee/sessions',
      body: _create('k'),
      kind: OutboxKind.sessionCreate,
    );
    await cache.clearExcept(8);
    expect(await cache.read(7, '/trainee/a'), isNull);
    expect(await cache.read(8, '/trainee/a'), isNotNull);
    expect(await Outbox(store).items(7), hasLength(1));
  });

  test('a late GET response after sign-out never writes the cache', () async {
    final gate = Completer<http.Response>();
    final cache = ResponseCache(MemoryOfflineStore());
    Object? owner = 7;
    final api =
        ApiClient(
            client: MockClient((_) => gate.future),
            baseUrl: 'http://x.test/api/v1',
          )
          ..authToken = 'tokA'
          ..cache = cache
          ..cacheOwner = (() => owner);
    final pending = api.get('/trainee/schedule');
    // Sign-out while the request is in flight.
    api.authToken = null;
    owner = null;
    gate.complete(http.Response(jsonEncode({'data': 'A private'}), 200));
    await pending;
    await pumpEventQueue();
    expect(await cache.sizeOf(7), 0);
  });

  test('retry reuses the token the request started with', () async {
    final seen = <String?>[];
    var calls = 0;
    final api =
        ApiClient(
            client: MockClient((r) async {
              seen.add(r.headers['Authorization']);
              if (++calls == 1) throw const SocketException('down');
              return http.Response('{}', 200);
            }),
            baseUrl: 'http://x.test/api/v1',
          )
          ..authToken = 'tokA'
          ..retryBackoff = const Duration(milliseconds: 20);
    final pending = api.get('/trainee/schedule');
    api.authToken = 'tokB';
    await pending;
    expect(seen, ['Bearer tokA', 'Bearer tokA']);
  });

  test('cache entries older than 14 days are not served', () async {
    var now = DateTime(2026, 12, 8);
    final cache = ResponseCache(MemoryOfflineStore(), clock: () => now);
    await cache.write(1, '/trainee/a', null, {'a': 1});
    now = now.add(const Duration(days: 13));
    expect(await cache.read(1, '/trainee/a'), isNotNull);
    now = now.add(const Duration(days: 2));
    expect(await cache.read(1, '/trainee/a'), isNull);
  });

  test('outbox items older than 30 days expire at the next start', () async {
    var now = DateTime(2026, 11, 1);
    final box = Outbox(MemoryOfflineStore(), clock: () => now);
    await _item(box, 1, 'old');
    now = DateTime(2026, 12, 8);
    await _item(box, 1, 'new');
    final sync = SyncService(
      outbox: box,
      userId: () => 1,
      isOnline: () => false,
      send: (_) async {},
      clock: () => now,
    );
    addTearDown(sync.dispose);
    await sync.userChanged();
    expect(sync.items.map((i) => i.clientSessionId), ['new']);
  });

  test('canSend false: the flush sends nothing', () async {
    final sent = <OutboxItem>[];
    var allowed = false;
    final box = Outbox(MemoryOfflineStore());
    await _item(box, 1, 'a');
    final sync = SyncService(
      outbox: box,
      userId: () => 1,
      isOnline: () => true,
      canSend: () => allowed,
      send: (item) async => sent.add(item),
    );
    addTearDown(sync.dispose);
    await sync.userChanged();
    await sync.flush();
    expect(sent, isEmpty);
    allowed = true;
    await sync.flush();
    expect(sent, hasLength(1));
  });

  test('sign out with "discard" deletes the unsynced entries', () async {
    final server = _Server()..online = true;
    final store = MemoryOfflineStore();
    final controller = _controller(server, store);
    controller.api.authToken = 'tok';
    controller.user = testUser();
    await _item(controller.outbox, 7, 'x');
    await controller.signOut(discardUnsynced: true);
    expect(await controller.outbox.items(7), isEmpty);
  });

  test('401 during restore deletes the restored user cache', () async {
    final server = _Server()
      ..online = true
      ..forceStatus = 401;
    final store = MemoryOfflineStore();
    final controller = _controller(server, store, token: 'tokenA');
    await store.write(
      offlineLastUserKey,
      AppController.ownerRecord(7, 'tokenA'),
    );
    await controller.responseCache.write(7, '/auth/me', null, _me(7));
    await controller.responseCache.write(7, '/trainee/x', null, {'a': 1});
    await _item(controller.outbox, 7, 'keep');
    expect(await controller.tryRestoreSession(), isFalse);
    await Future<void>.delayed(const Duration(milliseconds: 50));
    expect(await controller.responseCache.read(7, '/trainee/x'), isNull);
    expect(await controller.responseCache.read(7, '/auth/me'), isNull);
    expect(await controller.outbox.items(7), hasLength(1));
  });

  test('a 401 on a retried GET after a user switch signs nobody out', () async {
    var calls = 0;
    var unauthorized = 0;
    final api =
        ApiClient(
            client: MockClient((r) async {
              if (++calls == 1) throw const SocketException('down');
              return http.Response('{}', 401);
            }),
            baseUrl: 'http://x.test/api/v1',
          )
          ..authToken = 'tokA'
          ..retryBackoff = const Duration(milliseconds: 20)
          ..onUnauthorized = (() => unauthorized++);
    final pending = api.get('/trainee/schedule');
    api.authToken = 'tokB';
    await expectLater(pending, throwsA(anything));
    expect(unauthorized, 0);
    // Control: the same 401 for the CURRENT token does sign out.
    calls = 1;
    await expectLater(api.get('/trainee/schedule'), throwsA(anything));
    expect(unauthorized, 1);
  });

  test('a queued food-log POST keeps the day it was created on', () async {
    final sent = <OutboxItem>[];
    final box = Outbox(MemoryOfflineStore());
    final sync = SyncService(
      outbox: box,
      userId: () => 1,
      isOnline: () => false,
      send: (item) async => sent.add(item),
    );
    addTearDown(sync.dispose);
    final food = OfflineFoodLogRepository(
      _FoodDown(),
      sync,
      isOffline: () => true,
    );
    final queuedOn = formatDateYdm(DateTime.now());
    await food.add(
      foodId: 5,
      meal: FoodMeal.lunch,
      amount: const FoodAmount.grams(100),
      clientEntryId: 'f',
    );
    expect(sync.items.single.body['date'], queuedOn);
    // Synced later (even after midnight): the stored body is unchanged.
    final stored = (await box.items(1)).single;
    expect(stored.body['date'], queuedOn);
  });
}

class _FoodDown implements FoodLogRepository {
  @override
  dynamic noSuchMethod(Invocation invocation) => throw StateError('offline');
}
