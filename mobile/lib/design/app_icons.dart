// Semantic icon names for the app, mapped to Phosphor (phosphor_flutter
// 2.1.0). `name` is the Regular glyph (inactive); `nameActive` is Fill (or
// Bold for simple glyphs) for selected/active states. Literal const IconData
// keeps icon-font tree-shaking working. Only directional icons (chevrons,
// arrows, send, logout) set matchTextDirection so they mirror in RTL.
// Codepoints are asserted against the package in test/design/app_icons_test.dart.
import 'package:flutter/widgets.dart';

abstract final class AppIcons {
  static const home = IconData(
    0xe2c2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const homeActive = IconData(
    0xe2c2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const workout = IconData(
    0xe0b6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const workoutActive = IconData(
    0xe0b6,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const nutrition = IconData(
    0xe262,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const nutritionActive = IconData(
    0xe262,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const spartanAi = IconData(
    0xe6a2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const spartanAiActive = IconData(
    0xe6a2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const profile = IconData(
    0xe4c2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const profileActive = IconData(
    0xe4c2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const trophy = IconData(
    0xe67e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const trophyActive = IconData(
    0xe67e,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const run = IconData(
    0xe730,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const runActive = IconData(
    0xe730,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const walk = IconData(
    0xe73a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const walkActive = IconData(
    0xe73a,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const bike = IconData(
    0xe0d6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const bikeActive = IconData(
    0xe0d6,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const swim = IconData(
    0xe736,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const swimActive = IconData(
    0xe736,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const rowing = IconData(
    0xe786,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const rowingActive = IconData(
    0xe786,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const trash = IconData(
    0xe4a6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const trashActive = IconData(
    0xe4a6,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const groups = IconData(
    0xe68e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const groupsActive = IconData(
    0xe68e,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendar = IconData(
    0xe108,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarActive = IconData(
    0xe108,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarNote = IconData(
    0xe7b4,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarNoteActive = IconData(
    0xe7b4,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarWeek = IconData(
    0xe10a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarWeekActive = IconData(
    0xe10a,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarBusy = IconData(
    0xe10c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarBusyActive = IconData(
    0xe10c,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarAvailable = IconData(
    0xe712,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarAvailableActive = IconData(
    0xe712,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarEdit = IconData(
    0xe714,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const calendarEditActive = IconData(
    0xe714,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const membership = IconData(
    0xe2c8,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const membershipActive = IconData(
    0xe2c8,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const play = IconData(
    0xe3d0,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const playActive = IconData(
    0xe3d0,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const playCircle = IconData(
    0xe3d2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const playCircleActive = IconData(
    0xe3d2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const pauseCircle = IconData(
    0xe3a0,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const pauseCircleActive = IconData(
    0xe3a0,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const lock = IconData(
    0xe2fa,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const lockActive = IconData(
    0xe2fa,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const lockTimed = IconData(
    0xed2c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const lockTimedActive = IconData(
    0xed2c,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const edit = IconData(
    0xe3b4,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const editActive = IconData(
    0xe3b4,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const add = IconData(
    0xe3d4,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const addActive = IconData(
    0xe3d4,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const remove = IconData(
    0xe32a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const removeActive = IconData(
    0xe32a,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const close = IconData(
    0xe4f6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const closeActive = IconData(
    0xe4f6,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const check = IconData(
    0xe182,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const checkActive = IconData(
    0xe182,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const checkCircle = IconData(
    0xe184,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const checkCircleActive = IconData(
    0xe184,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const cancelCircle = IconData(
    0xe4f8,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const cancelCircleActive = IconData(
    0xe4f8,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const timer = IconData(
    0xe492,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const timerActive = IconData(
    0xe492,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const weight = IconData(
    0xe750,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const weightActive = IconData(
    0xe750,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const chevronForward = IconData(
    0xe13a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const chevronForwardActive = IconData(
    0xe13a,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const chevronBack = IconData(
    0xe138,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const chevronBackActive = IconData(
    0xe138,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const arrowForward = IconData(
    0xe06c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const arrowForwardActive = IconData(
    0xe06c,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const arrowBack = IconData(
    0xe058,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const arrowBackActive = IconData(
    0xe058,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const arrowUp = IconData(
    0xe08e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const arrowUpActive = IconData(
    0xe08e,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const arrowDown = IconData(
    0xe03e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const arrowDownActive = IconData(
    0xe03e,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const search = IconData(
    0xe30c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const searchActive = IconData(
    0xe30c,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const searchOff = IconData(
    0xe30e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const searchOffActive = IconData(
    0xe30e,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const receipt = IconData(
    0xe3ec,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const receiptActive = IconData(
    0xe3ec,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const payments = IconData(
    0xe588,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const paymentsActive = IconData(
    0xe588,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const notifications = IconData(
    0xe0ce,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const notificationsActive = IconData(
    0xe0ce,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const medal = IconData(
    0xe320,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const medalActive = IconData(
    0xe320,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const fire = IconData(
    0xe242,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const fireActive = IconData(
    0xe242,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const error = IconData(
    0xe4e2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const errorActive = IconData(
    0xe4e2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const warning = IconData(
    0xe4e0,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const warningActive = IconData(
    0xe4e0,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const offline = IconData(
    0xe1b6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const offlineActive = IconData(
    0xe1b6,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const assignment = IconData(
    0xe198,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const assignmentActive = IconData(
    0xe198,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const body = IconData(
    0xe72e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const bodyActive = IconData(
    0xe72e,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const premium = IconData(
    0xe616,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const premiumActive = IconData(
    0xe616,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const visibility = IconData(
    0xe220,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const visibilityActive = IconData(
    0xe220,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const visibilityOff = IconData(
    0xe224,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const visibilityOffActive = IconData(
    0xe224,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const verifiedUser = IconData(
    0xe40c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const verifiedUserActive = IconData(
    0xe40c,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const verified = IconData(
    0xe606,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const verifiedActive = IconData(
    0xe606,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const translate = IconData(
    0xe4a2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const translateActive = IconData(
    0xe4a2,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const syncProblem = IconData(
    0xe094,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const syncProblemActive = IconData(
    0xe094,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const measure = IconData(
    0xe6b8,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const measureActive = IconData(
    0xe6b8,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const gymnastics = IconData(
    0xecfe,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const gymnasticsActive = IconData(
    0xecfe,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const shield = IconData(
    0xe40a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const shieldActive = IconData(
    0xe40a,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const send = IconData(
    0xe396,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const sendActive = IconData(
    0xe396,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const mindfulness = IconData(
    0xe6cc,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const mindfulnessActive = IconData(
    0xe6cc,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const schedule = IconData(
    0xe19a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const scheduleActive = IconData(
    0xe19a,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const radioOff = IconData(
    0xe18a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const radioOffActive = IconData(
    0xe18a,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const stats = IconData(
    0xe156,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const statsActive = IconData(
    0xe156,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const barChart = IconData(
    0xe150,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const barChartActive = IconData(
    0xe150,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const ai = IconData(
    0xe74e,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const aiActive = IconData(
    0xe74e,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const pending = IconData(
    0xe2b2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const pendingActive = IconData(
    0xe2b2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const more = IconData(
    0xe1fe,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const moreActive = IconData(
    0xe1fe,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const book = IconData(
    0xe0e6,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const bookActive = IconData(
    0xe0e6,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const logout = IconData(
    0xe42a,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const logoutActive = IconData(
    0xe42a,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
    matchTextDirection: true,
  );
  static const tag = IconData(
    0xe478,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const tagActive = IconData(
    0xe478,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const history = IconData(
    0xe1a0,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const historyActive = IconData(
    0xe1a0,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const flag = IconData(
    0xe244,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const flagActive = IconData(
    0xe244,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const checklist = IconData(
    0xeadc,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const checklistActive = IconData(
    0xeadc,
    fontFamily: 'PhosphorBold',
    fontPackage: 'phosphor_flutter',
  );
  static const copy = IconData(
    0xe1ca,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const copyActive = IconData(
    0xe1ca,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const focus = IconData(
    0xe1d8,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const focusActive = IconData(
    0xe1d8,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const announce = IconData(
    0xe324,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const announceActive = IconData(
    0xe324,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const bolt = IconData(
    0xe2de,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const boltActive = IconData(
    0xe2de,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const hand = IconData(
    0xe298,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const handActive = IconData(
    0xe298,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const sparkle = IconData(
    0xe6a2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const sparkleActive = IconData(
    0xe6a2,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const settings = IconData(
    0xe272,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const settingsActive = IconData(
    0xe272,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const info = IconData(
    0xe2ce,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const infoActive = IconData(
    0xe2ce,
    fontFamily: 'PhosphorFill',
    fontPackage: 'phosphor_flutter',
  );
  static const dragHandle = IconData(
    0xeae2,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const caretDown = IconData(
    0xe136,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
  static const caretUp = IconData(
    0xe13c,
    fontFamily: 'PhosphorRegular',
    fontPackage: 'phosphor_flutter',
  );
}
