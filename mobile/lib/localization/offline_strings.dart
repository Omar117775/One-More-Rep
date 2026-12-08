import 'package:flutter/widgets.dart';

import 'app_strings.dart';

/// English/Arabic copy for offline mode: banner, sync sheet, "saved on this
/// phone" messages and the "needs internet" state. Kept apart from the (very
/// large) [AppStrings] table.
class OfflineStrings {
  const OfflineStrings({
    required this.offlineBanner,
    required this.cachedAtTemplate,
    required this.syncingTemplate,
    required this.connecting,
    required this.couldntSyncOne,
    required this.couldntSyncTemplate,
    required this.syncSheetTitle,
    required this.retry,
    required this.discard,
    required this.discardTitle,
    required this.discardMessage,
    required this.cancel,
    required this.kindSession,
    required this.kindSessionUpdate,
    required this.reasonSubscriptionExpired,
    required this.reasonFeatureRequired,
    required this.reasonActivation,
    required this.reasonGeneric,
    required this.savedOnPhone,
    required this.draftSavedOnPhone,
    required this.waitingToSync,
    required this.pendingReadOnly,
    required this.needsInternetTitle,
    required this.needsInternetBody,
    required this.aiNeedsInternetTitle,
    required this.aiNeedsInternetBody,
    required this.signOutUnsyncedTemplate,
    required this.signOutUnsyncedOne,
    required this.signOutKeep,
    required this.signOutDiscard,
    required this.discardAllTitle,
    required this.discardAllMessage,
  });

  final String offlineBanner;

  /// `{time}` is replaced by the save time.
  final String cachedAtTemplate;

  /// `{n}` is replaced by the number of entries.
  final String syncingTemplate;
  final String connecting;
  final String couldntSyncOne;
  final String couldntSyncTemplate;
  final String syncSheetTitle;
  final String retry;
  final String discard;
  final String discardTitle;
  final String discardMessage;
  final String cancel;
  final String kindSession;
  final String kindSessionUpdate;
  final String reasonSubscriptionExpired;
  final String reasonFeatureRequired;
  final String reasonActivation;
  final String reasonGeneric;
  final String savedOnPhone;
  final String draftSavedOnPhone;
  final String waitingToSync;
  final String pendingReadOnly;
  final String needsInternetTitle;
  final String needsInternetBody;
  final String aiNeedsInternetTitle;
  final String aiNeedsInternetBody;
  final String signOutUnsyncedTemplate;
  final String signOutUnsyncedOne;
  final String signOutKeep;
  final String signOutDiscard;
  final String discardAllTitle;
  final String discardAllMessage;

  String cachedAt(String time) => cachedAtTemplate.replaceFirst('{time}', time);

  String syncing(String count) => syncingTemplate.replaceFirst('{n}', count);

  String couldntSync(int n, String count) =>
      n == 1 ? couldntSyncOne : couldntSyncTemplate.replaceFirst('{n}', count);

  String signOutUnsynced(int n, String count) => n == 1
      ? signOutUnsyncedOne
      : signOutUnsyncedTemplate.replaceFirst('{n}', count);

  static const english = OfflineStrings(
    offlineBanner: "You're offline. Entries are saved on this phone.",
    cachedAtTemplate: 'Showing data saved at {time}',
    syncingTemplate: 'Syncing {n}…',
    connecting: 'Connecting to the server…',
    couldntSyncOne: "1 entry couldn't sync",
    couldntSyncTemplate: "{n} entries couldn't sync",
    syncSheetTitle: "Entries that couldn't sync",
    retry: 'Retry',
    discard: 'Discard',
    discardTitle: 'Discard this entry?',
    discardMessage: 'It will be deleted from this phone and will not be sent to the server.',
    cancel: 'Cancel',
    kindSession: 'Workout',
    kindSessionUpdate: 'Workout update',
    reasonSubscriptionExpired:
        'Your subscription has expired. Renew it, then retry.',
    reasonFeatureRequired: "Your plan doesn't include this feature.",
    reasonActivation: 'Activate your account, then retry.',
    reasonGeneric: 'The server did not accept this entry.',
    savedOnPhone: "Saved on this phone. It will sync when you're online.",
    draftSavedOnPhone:
        'Draft saved on this phone. Finish the workout to sync it.',
    waitingToSync: 'Waiting to sync',
    pendingReadOnly:
        'This workout is waiting to sync. You can edit it after it syncs.',
    needsInternetTitle: 'This needs an internet connection',
    needsInternetBody: 'Connect to Wi-Fi or mobile data to use this. Your workouts keep saving on this phone.',
    aiNeedsInternetTitle: 'Spartan AI needs internet',
    aiNeedsInternetBody:
        'Connect to Wi-Fi or mobile data to chat with Spartan AI.',
    signOutUnsyncedTemplate: "{n} entries haven't synced. They stay on this phone and sync next time you sign in.",
    signOutUnsyncedOne: "1 entry hasn't synced. It stays on this phone and syncs next time you sign in.",
    signOutKeep: 'Keep and sign out',
    signOutDiscard: 'Discard and sign out',
    discardAllTitle: 'Discard unsynced entries?',
    discardAllMessage: 'They will be deleted from this phone and will not be sent to the server.',
  );

  static const arabic = OfflineStrings(
    offlineBanner: 'أنت غير متصل. يتم حفظ البيانات على هذا الهاتف.',
    cachedAtTemplate: 'عرض بيانات محفوظة في {time}',
    syncingTemplate: 'جارٍ مزامنة {n}…',
    connecting: 'جارٍ الاتصال بالخادم…',
    couldntSyncOne: 'تعذّرت مزامنة عنصر واحد',
    couldntSyncTemplate: 'تعذّرت مزامنة {n} عناصر',
    syncSheetTitle: 'عناصر تعذّرت مزامنتها',
    retry: 'إعادة المحاولة',
    discard: 'حذف',
    discardTitle: 'حذف هذا العنصر؟',
    discardMessage: 'سيتم حذفه من هذا الهاتف ولن يُرسل إلى الخادم.',
    cancel: 'إلغاء',
    kindSession: 'تمرين',
    kindSessionUpdate: 'تعديل تمرين',
    reasonSubscriptionExpired: 'انتهى اشتراكك. جدّده ثم أعد المحاولة.',
    reasonFeatureRequired: 'باقتك لا تشمل هذه الميزة.',
    reasonActivation: 'فعّل حسابك ثم أعد المحاولة.',
    reasonGeneric: 'لم يقبل الخادم هذا العنصر.',
    savedOnPhone: 'تم الحفظ على هذا الهاتف. ستتم المزامنة عند عودة الاتصال.',
    draftSavedOnPhone: 'تم حفظ المسودة على هذا الهاتف. أنهِ التمرين لمزامنته.',
    waitingToSync: 'بانتظار المزامنة',
    pendingReadOnly: 'هذا التمرين بانتظار المزامنة. يمكنك تعديله بعد المزامنة.',
    needsInternetTitle: 'هذه الميزة تحتاج إلى اتصال بالإنترنت',
    needsInternetBody: 'اتصل بالواي فاي أو بيانات الجوال لاستخدامها. تمارينك تُحفظ على هذا الهاتف.',
    aiNeedsInternetTitle: 'سبارتن AI يحتاج إلى إنترنت',
    aiNeedsInternetBody:
        'اتصل بالواي فاي أو بيانات الجوال للتحدث مع سبارتن AI.',
    signOutUnsyncedTemplate: 'لم تتم مزامنة {n} عناصر. ستبقى على هذا الهاتف وتتم مزامنتها عند تسجيل الدخول المرة القادمة.',
    signOutUnsyncedOne: 'لم تتم مزامنة عنصر واحد. سيبقى على هذا الهاتف ويتم مزامنته عند تسجيل الدخول المرة القادمة.',
    signOutKeep: 'الاحتفاظ وتسجيل الخروج',
    signOutDiscard: 'حذف وتسجيل الخروج',
    discardAllTitle: 'حذف العناصر غير المتزامنة؟',
    discardAllMessage: 'سيتم حذفها من هذا الهاتف ولن تُرسل إلى الخادم.',
  );

  static OfflineStrings forLocale(String localeName) =>
      localeName == 'ar' ? arabic : english;

  static OfflineStrings of(BuildContext context) =>
      forLocale(AppStrings.of(context).localeName);
}
