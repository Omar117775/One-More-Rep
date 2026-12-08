import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:mobile/core/api_client.dart';
import 'package:mobile/core/api_exception.dart';
import 'package:mobile/core/offline/offline_store.dart';
import 'package:mobile/core/offline/outbox.dart';
import 'package:mobile/core/offline/response_cache.dart';
import 'package:mobile/core/offline/sync_service.dart';

Map<String, dynamic> _create(String key, {String notes = ''}) => {
  'assignment_id': 1,
  'client_session_id': key,
  'started_at': '2026-12-08T09:00:00Z',
  'notes': notes,
  'sets': <Map<String, dynamic>>[],
};

void main() {
  group('outbox', () {
    test('persists items across instances (FIFO)', () async {
      final store = MemoryOfflineStore();
      final box = Outbox(store);
      await box.enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('a'),
        kind: OutboxKind.sessionCreate,
      );
      await box.enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('b'),
        kind: OutboxKind.sessionCreate,
      );
      final reopened = await Outbox(store).items(1);
      expect(reopened.map((i) => i.clientSessionId), ['a', 'b']);
      expect(reopened.first.status, OutboxStatus.pending);
    });

    test('coalesces one PATCH per session and one create per key', () async {
      final box = Outbox(MemoryOfflineStore());
      final first = await box.enqueue(
        userId: 1,
        method: 'PATCH',
        path: '/trainee/sessions/9',
        body: {'notes': 'old'},
        kind: OutboxKind.sessionUpdate,
      );
      await box.enqueue(
        userId: 1,
        method: 'PATCH',
        path: '/trainee/sessions/10',
        body: {'notes': 'other'},
        kind: OutboxKind.sessionUpdate,
      );
      final latest = await box.enqueue(
        userId: 1,
        method: 'PATCH',
        path: '/trainee/sessions/9',
        body: {'notes': 'new'},
        kind: OutboxKind.sessionUpdate,
      );
      await box.enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('k', notes: '1'),
        kind: OutboxKind.sessionCreate,
      );
      await box.enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('k', notes: '2'),
        kind: OutboxKind.sessionCreate,
      );
      final items = await box.items(1);
      expect(items, hasLength(3));
      expect(latest.id, first.id, reason: 'keeps its queue position');
      expect(items.first.body['notes'], 'new');
      expect(items.last.body['notes'], '2');
    });

    test('only whitelisted idempotent writes can be queued', () async {
      final box = Outbox(MemoryOfflineStore());
      Future<void> queue(String method, String path, Map<String, dynamic> b) =>
          box.enqueue(
            userId: 1,
            method: method,
            path: path,
            body: b,
            kind: OutboxKind.sessionCreate,
          );
      await expectLater(
        queue('POST', '/trainee/sessions', {'assignment_id': 1}),
        throwsArgumentError,
        reason: 'create without client_session_id',
      );
      await expectLater(
        queue('POST', '/trainee/cardio', {}),
        throwsArgumentError,
      );
      await expectLater(
        queue('DELETE', '/trainee/sessions/9', {}),
        throwsArgumentError,
      );
      await expectLater(
        queue('PATCH', '/trainee/profile', {}),
        throwsArgumentError,
      );
      expect(await box.items(1), isEmpty);
    });

    test('items are isolated per user', () async {
      final store = MemoryOfflineStore();
      final box = Outbox(store);
      await box.enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('mine'),
        kind: OutboxKind.sessionCreate,
      );
      await box.enqueue(
        userId: 11,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('theirs'),
        kind: OutboxKind.sessionCreate,
      );
      expect((await box.items(1)).single.clientSessionId, 'mine');
      expect((await box.items(11)).single.clientSessionId, 'theirs');
      expect(await box.items(2), isEmpty);
      await box.clearUser(1);
      expect(await box.items(1), isEmpty);
      expect(await box.items(11), hasLength(1));
    });
  });

  group('response cache', () {
    test('what may be cached', () {
      bool c(String p, [Map<String, String>? q]) =>
          ResponseCache.isCacheable(p, q);
      expect(c('/trainee/sessions', {'page': '1'}), isTrue);
      expect(c('/trainee/nutrition/day', {'date': '2026-12-08'}), isTrue);
      expect(c('/auth/me'), isTrue);
      expect(c('/auth/login'), isFalse);
      expect(c('/auth/logout'), isFalse);
      expect(c('/trainee/ai/conversations'), isFalse);
      expect(c('/ai/suggestions'), isFalse);
      expect(c('/payments/5'), isFalse);
      expect(c('/trainee/checkout/plans'), isFalse);
      expect(c('/foods', {'q': 'rice'}), isFalse);
      expect(c('/trainee/foods/search', {'q': 'rice'}), isFalse);
      expect(c('/trainee/exercises', {'search': 'bench'}), isFalse);
      expect(c('/exercises'), isFalse);
    });

    test('round trip, newest copy wins', () async {
      final cache = ResponseCache(MemoryOfflineStore());
      await cache.write(1, '/trainee/sessions', {'page': '1'}, {'v': 1});
      await cache.write(1, '/trainee/sessions', {'page': '1'}, {'v': 2});
      final hit = await cache.read(1, '/trainee/sessions', {'page': '1'});
      expect((hit!.body as Map)['v'], 2);
      expect(await cache.read(1, '/trainee/sessions', {'page': '2'}), isNull);
      expect(await cache.read(2, '/trainee/sessions', {'page': '1'}), isNull);
    });

    test('3 MB style cap evicts the oldest entries', () async {
      var now = DateTime(2026, 12, 8, 10);
      final cache = ResponseCache(
        MemoryOfflineStore(),
        maxBytes: 400,
        clock: () => now,
      );
      final blob = 'x' * 100;
      for (final name in ['one', 'two', 'three', 'four', 'five']) {
        now = now.add(const Duration(seconds: 1));
        await cache.write(1, '/trainee/$name', null, {'d': blob});
      }
      expect(await cache.sizeOf(1), lessThanOrEqualTo(400));
      expect(await cache.read(1, '/trainee/one', null), isNull);
      expect(await cache.read(1, '/trainee/five', null), isNotNull);
      // A single response over the cap is never stored.
      await cache.write(1, '/trainee/huge', null, {'d': 'y' * 1000});
      expect(await cache.read(1, '/trainee/huge', null), isNull);
    });

    test('clearUser deletes only that user cache', () async {
      final store = MemoryOfflineStore();
      final cache = ResponseCache(store);
      await cache.write(1, '/trainee/a', null, {'a': 1});
      await cache.write(11, '/trainee/a', null, {'a': 2});
      await Outbox(store).enqueue(
        userId: 1,
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('keep'),
        kind: OutboxKind.sessionCreate,
      );
      await cache.clearUser(1);
      expect(await cache.read(1, '/trainee/a', null), isNull);
      expect(await cache.read(11, '/trainee/a', null), isNotNull);
      expect(
        await Outbox(store).items(1),
        hasLength(1),
        reason: 'unsynced writes survive a cache wipe',
      );
    });

    group('through ApiClient', () {
      late List<String> calls;
      late Object? Function() respond;
      late ApiClient api;
      late ResponseCache cache;
      DateTime? servedAt;
      var offlineKnown = false;

      setUp(() {
        calls = [];
        servedAt = null;
        offlineKnown = false;
        respond = () => http.Response(jsonEncode({'data': 'fresh'}), 200);
        cache = ResponseCache(MemoryOfflineStore());
        api =
            ApiClient(
                client: MockClient((request) async {
                  calls.add('${request.method} ${request.url.path}');
                  final result = respond();
                  if (result is http.Response) return result;
                  throw result!;
                }),
                baseUrl: 'http://x.test/api/v1',
              )
              ..authToken = 't'
              ..retryBackoff = Duration.zero
              ..cache = cache
              ..cacheOwner = (() => 1)
              ..knownOffline = (() => offlineKnown)
              ..onServedFromCache = ((at) => servedAt = at);
      });

      test('network failure serves the cached body and flags it', () async {
        await api.get('/trainee/schedule');
        await pumpEventQueue();
        respond = () => const SocketException('Failed host lookup');
        final body = await api.get('/trainee/schedule');
        expect((body as Map)['data'], 'fresh');
        expect(servedAt, isNotNull);
      });

      test('no cached copy: the network error is thrown as before', () async {
        respond = () => const SocketException('Failed host lookup');
        await expectLater(
          api.get('/trainee/schedule'),
          throwsA(isA<ApiException>().having((e) => e.isNetwork, 'net', true)),
        );
        expect(servedAt, isNull);
      });

      test(
        'known offline answers from the cache without any request',
        () async {
          await api.get('/trainee/schedule');
          await pumpEventQueue();
          calls.clear();
          offlineKnown = true;
          final body = await api.get('/trainee/schedule');
          expect((body as Map)['data'], 'fresh');
          expect(calls, isEmpty);
          expect(servedAt, isNotNull);
        },
      );

      test('error responses are never cached or served', () async {
        respond = () => http.Response(jsonEncode({'message': 'boom'}), 500);
        await expectLater(
          api.get('/trainee/schedule'),
          throwsA(isA<ApiException>()),
        );
        await pumpEventQueue();
        expect(await cache.read(1, '/trainee/schedule'), isNull);
        // And a later outage does not resurrect an error body.
        respond = () => const SocketException('Failed host lookup');
        await expectLater(
          api.get('/trainee/schedule'),
          throwsA(isA<ApiException>()),
        );
      });

      test('a later 500 keeps the last good copy untouched', () async {
        await api.get('/trainee/schedule');
        await pumpEventQueue();
        respond = () => http.Response('{}', 500);
        await expectLater(
          api.get('/trainee/schedule'),
          throwsA(isA<ApiException>()),
        );
        final hit = await cache.read(1, '/trainee/schedule');
        expect((hit!.body as Map)['data'], 'fresh');
      });

      test('AI, auth, search and payments are never stored', () async {
        for (final path in [
          '/trainee/ai/x',
          '/auth/login',
          '/payments/3',
          '/trainee/foods/search',
        ]) {
          await api.get(path);
        }
        await api.get('/trainee/foods', query: {'q': 'rice'});
        await pumpEventQueue();
        expect(await cache.sizeOf(1), 0);
      });

      test('nothing is cached without an owner or a token', () async {
        api.cacheOwner = () => null;
        await api.get('/trainee/schedule');
        await pumpEventQueue();
        expect(await cache.sizeOf(1), 0);
      });
    });
  });

  group('sync service', () {
    late MemoryOfflineStore store;
    late Outbox box;
    late List<OutboxItem> sent;
    late Object? Function(OutboxItem) script;
    late bool online;
    late Object? user;
    late DateTime now;
    late int synced;
    late SyncService sync;
    late ChangeNotifier connectivity;

    ApiException server(int status, {String? code, String message = 'srv'}) =>
        ApiException.server(message: message, statusCode: status, code: code);

    Future<void> add(String key, {Object uid = 1}) => box.enqueue(
      userId: uid,
      method: 'POST',
      path: '/trainee/sessions',
      body: _create(key),
      kind: OutboxKind.sessionCreate,
    );

    SyncService build() => SyncService(
      outbox: box,
      userId: () => user,
      isOnline: () => online,
      connectivity: connectivity,
      clock: () => now,
      onSynced: () => synced++,
      send: (item) async {
        sent.add(item);
        final result = script(item);
        if (result != null) throw result;
      },
    );

    setUp(() {
      store = MemoryOfflineStore();
      box = Outbox(store);
      sent = [];
      script = (_) => null;
      online = true;
      user = 1;
      now = DateTime(2026, 12, 8, 12);
      synced = 0;
      connectivity = ChangeNotifier();
      sync = build();
    });

    tearDown(() => sync.dispose());

    test('2xx removes the item and notifies for a refresh', () async {
      await add('a');
      await sync.userChanged();
      await sync.flush();
      expect(sent.map((i) => i.clientSessionId), ['a']);
      expect(await box.items(1), isEmpty);
      expect(synced, 1);
      expect(sync.syncRevision.value, 1);
    });

    test('network failure stops the run and keeps everything', () async {
      await add('a');
      await add('b');
      script = (_) => ApiException.failure(NetworkFailureKind.noNetwork);
      await sync.userChanged();
      await sync.flush();
      expect(sent, hasLength(1), reason: 'stopped after the first failure');
      expect(await box.items(1), hasLength(2));
      expect(synced, 0);
    });

    test('401 stops and keeps the items pending', () async {
      await add('a');
      await add('b');
      script = (_) => server(401);
      await sync.userChanged();
      await sync.flush();
      expect(sent, hasLength(1));
      final items = await box.items(1);
      expect(items.map((i) => i.status), everyElement(OutboxStatus.pending));
    });

    test('403 subscription expired blocks it and continues', () async {
      await add('a');
      await add('b');
      script = (i) => i.clientSessionId == 'a'
          ? server(403, code: 'subscription_expired')
          : null;
      await sync.userChanged();
      await sync.flush();
      final items = await box.items(1);
      expect(items.single.clientSessionId, 'a');
      expect(items.single.status, OutboxStatus.blocked);
      expect(items.single.lastCode, 'subscription_expired');
      expect(sent.map((i) => i.clientSessionId), ['a', 'b']);
      // Skipped until a manual retry or the next start.
      sent.clear();
      await sync.flush();
      expect(sent, isEmpty);
      await sync.userChanged();
      await sync.flush();
      expect(sent.map((i) => i.clientSessionId), ['a'], reason: 'next start');
    });

    test('409/422 mark it failed with the server message', () async {
      await add('a');
      script = (_) => server(422, message: 'Bad sets');
      await sync.userChanged();
      await sync.flush();
      final item = (await box.items(1)).single;
      expect(item.status, OutboxStatus.failed);
      expect(item.lastError, 'Bad sets');
      sent.clear();
      await sync.flush();
      expect(sent, isEmpty, reason: 'failed items wait for the user');
      script = (_) => null;
      await sync.retry(item.id);
      expect(await box.items(1), isEmpty);
    });

    test('5xx backs off 30 s doubling, then fails after 10 attempts', () async {
      await add('a');
      script = (_) => server(503);
      await sync.userChanged();
      await sync.flush();
      expect(sent, hasLength(1));
      expect((await box.items(1)).single.attempts, 1);
      // Too early: not retried.
      await sync.flush();
      expect(sent, hasLength(1));
      now = now.add(const Duration(seconds: 31));
      await sync.flush();
      expect(sent, hasLength(2));
      // Second delay is 60 s.
      now = now.add(const Duration(seconds: 31));
      await sync.flush();
      expect(sent, hasLength(2));
      for (var i = 0; i < 12; i++) {
        now = now.add(const Duration(minutes: 11));
        await sync.flush();
      }
      final item = (await box.items(1)).single;
      expect(item.attempts, 10);
      expect(item.status, OutboxStatus.failed);
      expect(sent, hasLength(10));
    });

    test('only the current user items are sent', () async {
      await add('mine');
      await add('theirs', uid: 2);
      await sync.userChanged();
      await sync.flush();
      expect(sent.map((i) => i.clientSessionId), ['mine']);
      expect(await box.items(2), hasLength(1));
      user = 2;
      await sync.userChanged();
      await sync.flush();
      expect(sent.map((i) => i.clientSessionId), ['mine', 'theirs']);
      user = null;
      await add('x');
      await sync.userChanged();
      await sync.flush();
      expect(sent, hasLength(2), reason: 'signed out sends nothing');
    });

    test('single flight: concurrent triggers never double-send', () async {
      await add('a');
      final gate = Completer<void>();
      final slow = SyncService(
        outbox: box,
        userId: () => user,
        isOnline: () => online,
        send: (item) async {
          sent.add(item);
          await gate.future;
        },
      );
      addTearDown(slow.dispose);
      await slow.userChanged();
      final first = slow.flush();
      final second = slow.flush();
      final third = slow.flush();
      await pumpEventQueue();
      gate.complete();
      await Future.wait([first, second, third]);
      await pumpEventQueue();
      expect(sent, hasLength(1));
      expect(await box.items(1), isEmpty);
    });

    test('offline: nothing is sent until connectivity comes back', () async {
      online = false;
      connectivity.notifyListeners();
      await sync.userChanged();
      await sync.enqueue(
        method: 'POST',
        path: '/trainee/sessions',
        body: _create('later'),
        kind: OutboxKind.sessionCreate,
      );
      await pumpEventQueue();
      expect(sent, isEmpty);
      expect(sync.unsyncedCount, 1);
      online = true;
      connectivity.notifyListeners();
      await pumpEventQueue();
      await pumpEventQueue();
      expect(sent.map((i) => i.clientSessionId), ['later']);
      expect(sync.unsyncedCount, 0);
      // Another "online" signal does not resend.
      connectivity.notifyListeners();
      await pumpEventQueue();
      expect(sent, hasLength(1));
    });

    test('a payload coalesced during the send is not lost', () async {
      final box2 = box;
      await box2.enqueue(
        userId: 1,
        method: 'PATCH',
        path: '/trainee/sessions/9',
        body: {'notes': 'v1'},
        kind: OutboxKind.sessionUpdate,
      );
      final gate = Completer<void>();
      final slow = SyncService(
        outbox: box,
        userId: () => user,
        isOnline: () => online,
        send: (item) async {
          sent.add(item);
          if (sent.length == 1) await gate.future;
        },
      );
      addTearDown(slow.dispose);
      await slow.userChanged();
      final run = slow.flush();
      await pumpEventQueue();
      await box2.enqueue(
        userId: 1,
        method: 'PATCH',
        path: '/trainee/sessions/9',
        body: {'notes': 'v2'},
        kind: OutboxKind.sessionUpdate,
      );
      gate.complete();
      await run;
      await pumpEventQueue();
      await slow.flush();
      expect(sent.map((i) => i.body['notes']), ['v1', 'v2']);
      expect(await box.items(1), isEmpty);
    });
  });
}
