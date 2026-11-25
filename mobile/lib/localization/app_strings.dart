import 'package:flutter/widgets.dart';

import '../core/api_exception.dart';
import 'connection_strings.dart';

/// Centralized English/Arabic strings. A simple typed strings map on purpose:
/// Flutter's built-in delegates handle localization plumbing, this only holds copy.
class AppStrings {
  const AppStrings(
    this.localeName, {
    required this.navWorkout,
    required this.navNutrition,
    required this.navSpartanAi,
    required this.navSpartanAiFull,
    required this.navProfile,
    required this.splashCta,
    required this.splashMotto,
    required this.splashTagline,
    required this.signInTitle,
    required this.signInSubtitle,
    required this.emailLabel,
    required this.passwordLabel,
    required this.signInButton,
    required this.signingIn,
    required this.errInvalidEmail,
    required this.errPasswordRequired,
    required this.errWrongCredentials,
    required this.navHome,
    required this.navTrain,
    required this.navCardio,
    required this.navProgress,
    required this.navSettings,
    required this.greetingMorning,
    required this.greetingAfternoon,
    required this.greetingEvening,
    required this.greetingNight,
    required this.homeActiveProgram,
    required this.homeNoProgram,
    required this.homeNoProgramSub,
    required this.homeBeginSession,
    required this.homeViewProgram,
    required this.homeQuickActions,
    required this.homeQuickWorkout,
    required this.homeQuickCardio,
    required this.homeQuickProgress,
    required this.homeQuickLibrary,
    required this.homeQuickPrograms,
    required this.homeWorkoutsSummary,
    required this.homeCardioSummary,
    required this.homeBodySummary,
    required this.homeCompanionIdle,
    required this.homeCompanionTraining,
    required this.homeCompanionSuccess,
    required this.homeCompanionMilestone,
    required this.homeNoWorkouts30,
    required this.homeNoCardio30,
    required this.homeNoBody30,
    required this.trainTitle,
    required this.trainNoAssignments,
    required this.trainNoAssignmentsSub,
    required this.trainActive,
    required this.trainUpcoming,
    required this.trainEnded,
    required this.trainDays,
    required this.trainStarts,
    required this.trainEnds,
    required this.openProgram,
    required this.exercisesCount,
    required this.targetSetsShort,
    required this.targetRepsShort,
    required this.targetWeightShort,
    required this.restShort,
    required this.dayLabel,
    required this.startSession,
    required this.workoutPathCoach,
    required this.workoutPathPersonal,
    required this.workoutCoachHeroTitle,
    required this.workoutCoachHeroSub,
    required this.workoutPersonalHeroTitle,
    required this.workoutPersonalHeroSub,
    required this.workoutBadgeCoach,
    required this.workoutBadgePersonal,
    required this.workoutNoCoachTitle,
    required this.workoutNoCoachSub,
    required this.workoutNoPlansTitle,
    required this.workoutNoPlansSub,
    required this.workoutInstructions,
    required this.workoutCoachSchedule,
    required this.workoutScheduleEmpty,
    required this.workoutMyPlans,
    required this.workoutMyPlansEmptyTitle,
    required this.workoutMyPlansEmptySub,
    required this.workoutCreateNew,
    required this.workoutStart,
    required this.workoutChooseDay,
    required this.workoutHistory,
    required this.workoutProgressPersonal,
    required this.workoutProgressCoach,
    required this.workoutStatSessions,
    required this.workoutStatVolume,
    required this.workoutStatRecords,
    required this.sessionHistory,
    required this.sessionNotes,
    required this.notesHint,
    required this.finishSession,
    required this.saveDraft,
    required this.saveChanges,
    required this.editSession,
    required this.addSet,
    required this.removeSet,
    required this.restTimerResting,
    required this.restTimerPaused,
    required this.restTimerReady,
    required this.restTimerDone,
    required this.restTimerStart,
    required this.restTimerPause,
    required this.restTimerResume,
    required this.restTimerReset,
    required this.restTimerSkip,
    required this.restTimerAgain,
    required this.restTimerAddTooltip,
    required this.restTimerSubTooltip,
    required this.restTimerSecondsUnit,
    required this.restTimerEdit,
    required this.restTimerApply,
    required this.restTimerSettingsTitle,
    required this.restTimerAutoStart,
    required this.restTimerAutoStartHint,
    required this.restTimerSound,
    required this.restTimerVibration,
    required this.restTimerAnnounce,
    required this.restTimerPausedAnnounce,
    required this.sessionSetsProgress,
    required this.setsDoneCount,
    required this.setTargetLabel,
    required this.setCompletedSemantics,
    required this.deleteSession,
    required this.deleteSessionConfirm,
    required this.sessionsEmpty,
    required this.sessionsEmptySub,
    required this.sessionStartedAt,
    required this.sessionCompletedAt,
    required this.completedBadge,
    required this.pendingBadge,
    required this.noSetsSelected,
    required this.saveSessionFailed,
    required this.cardioTitle,
    required this.addCardio,
    required this.editCardio,
    required this.activityType,
    required this.activityRun,
    required this.activityWalk,
    required this.activityCycling,
    required this.activitySwimming,
    required this.activityRowing,
    required this.activityOther,
    required this.durationMinutes,
    required this.distanceKm,
    required this.avgHeartRate,
    required this.performedAt,
    required this.deleteEntry,
    required this.deleteEntryConfirm,
    required this.cardioEmpty,
    required this.cardioEmptySub,
    required this.progressTitle,
    required this.range7,
    required this.range30,
    required this.range90,
    required this.range365,
    required this.chartBodyWeight,
    required this.chartWorkoutVolume,
    required this.chartCardioDuration,
    required this.trendOver,
    required this.trendVsFirstWeek,
    required this.trendSteady,
    required this.trendNoComparison,
    required this.addMeasurement,
    required this.editMeasurement,
    required this.weightKg,
    required this.bodyFatPercentage,
    required this.waistCm,
    required this.chestCm,
    required this.armCm,
    required this.measuredOn,
    required this.measurementsHeader,
    required this.measurementsEmpty,
    required this.measurementsEmptySub,
    required this.deleteMeasurement,
    required this.deleteMeasurementConfirm,
    required this.settingsTitle,
    required this.languageSection,
    required this.languageEnglish,
    required this.languageArabic,
    required this.apiBaseUrl,
    required this.savedNote,
    required this.signOut,
    required this.signOutConfirm,
    required this.aboutSection,
    required this.appVersionLabel,
    required this.profileNote,
    required this.ok,
    required this.cancel,
    required this.delete,
    required this.retry,
    required this.requiredField,
    required this.invalidNumber,
    required this.seeAll,
    required this.noDataForPeriod,
    required this.errorGeneric,
    required this.loadingLabel,
    required this.today,
    required this.last30Days,
    // Profile (P4 mock)
    required this.profileTitle,
    required this.profileJoined,
    required this.profileStatsHeader,
    required this.profileStatSessions,
    required this.profileStatStreak,
    required this.profileStatVolume,
    required this.profileWeeklyGoalHeader,
    required this.profileSessionsShort,
    required this.profileGoalsHeader,
    required this.profileEditCta,
    required this.profileBodyHeader,
    required this.profileOpenProgress,
    required this.unitCentimeters,
    required this.unitYears,
    // Nutrition (P4 mock)
    required this.nutritionTitle,
    required this.nutritionAddMeal,
    required this.unitKcal,
    required this.unitGrams,
    // Subscriptions / payments / vouchers (P4 mock)
    required this.subscriptionsTitle,
    required this.subscriptionsCurrentHeader,
    required this.subscriptionsDaysRemaining,
    required this.subscriptionsPlansHeader,
    required this.planSelectCta,
    required this.settingsAccountSection,
    required this.settingsSubscriptionsRow,
    required this.paymentsTitle,
    required this.paymentsReferenceLabel,
    required this.paymentsReferenceHint,
    required this.paymentsSubmitCta,
    required this.paymentsSubmittedToast,
    required this.paymentsInfoNote,
    required this.paymentsHistoryHeader,
    required this.paymentStatusPending,
    required this.paymentStatusApproved,
    required this.paymentsPrivacyNote,
    required this.voucherSectionHeader,
    required this.voucherCodeLabel,
    required this.voucherRedeemCta,
    required this.voucherInfoNote,
    required this.subActiveUntil,
    required this.subStatusActive,
    required this.subStatusExpired,
    required this.subExpiredTitle,
    required this.subExpiredBody,
    required this.subNoneTitle,
    required this.subNoneBody,
    required this.subNextStarts,
    required this.subDurationDay,
    required this.subDurationWeek,
    required this.subDurationMonth,
    required this.subDurationYear,
    required this.plansEmpty,
    required this.plansEmptySub,
    required this.paymentsAndReceiptsRow,
    required this.paymentsMethodsHeader,
    required this.paymentMethodVodafoneCash,
    required this.paymentMethodBankTransfer,
    required this.paymentsPlanLabel,
    required this.paymentsPayerLabel,
    required this.paymentsAmountLabel,
    required this.paymentsAmountInvalid,
    required this.paymentsDateLabel,
    required this.paymentsDiscountLabel,
    required this.paymentsNoDiscount,
    required this.paymentsShortField,
    required this.paymentsEvidenceNote,
    required this.paymentsPriceNote,
    required this.paymentsEmpty,
    required this.paymentsEmptySub,
    required this.paymentStatusRejected,
    required this.paymentsReasonLabel,
    required this.paymentsThrottled,
    required this.paymentsFailed,
    required this.paymentsPriceRow,
    required this.paymentsFinalRow,
    required this.paymentsStatusRow,
    required this.paymentsDateRow,
    required this.paymentsMethodRow,
    required this.receiptsHeader,
    required this.receiptsTitle,
    required this.receiptsEmpty,
    required this.receiptsEmptySub,
    required this.receiptTotal,
    required this.receiptVoid,
    required this.receiptIssued,
    required this.redeemEmpty,
    required this.redeemSuccess,
    required this.redeemInvalid,
    required this.redeemThrottled,
    required this.redeemNetwork,
    required this.subRequiredTitle,
    required this.subRequiredBody,
    required this.subRequiredCta,
    required this.libraryAllCategories,
    required this.programsCoachSection,
    required this.programsOwnSection,
    required this.programsCoachReadOnly,
    required this.programsEmpty,
    required this.programsEmptySub,
    required this.programsOwnEmpty,
    required this.programsCreate,
    required this.programsInactive,
    required this.programsEdit,
    required this.programsDeactivate,
    required this.programsDeactivateConfirm,
    required this.programsReactivate,
    required this.programsDeactivated,
    required this.programsReactivated,
    required this.programsWriteFailed,
    required this.programsCardioPlan,
    required this.programsSaved,
    required this.builderCreateTitle,
    required this.builderEditTitle,
    required this.builderNameLabel,
    required this.builderDescriptionLabel,
    required this.builderDaysSection,
    required this.builderAddDay,
    required this.builderDayNameLabel,
    required this.builderDayNameHint,
    required this.builderRemove,
    required this.builderMoveUp,
    required this.builderMoveDown,
    required this.builderAddExercise,
    required this.builderAddCardio,
    required this.builderSave,
    required this.builderFixErrors,
    required this.builderSetsLabel,
    required this.builderRepsMinLabel,
    required this.builderRepsMaxLabel,
    required this.builderWeightLabel,
    required this.builderDurationSecLabel,
    required this.builderDurationMinLabel,
    required this.builderDistanceLabel,
    required this.builderRestLabel,
    required this.builderCardioActivity,
    required this.builderCardioNotes,
    required this.metricWeightReps,
    required this.metricBodyweightReps,
    required this.metricDuration,
    required this.metricDistanceDuration,
    required this.issueRequired,
    required this.issueNameLength,
    required this.issueDayNameLength,
    required this.issueTooManyDays,
    required this.issueNoExercises,
    required this.issueTooManyExercises,
    required this.issueTooManyCardio,
    required this.issueSets,
    required this.issueReps,
    required this.issueRepsOrder,
    required this.issueWeight,
    required this.issueDuration,
    required this.issueDistance,
    required this.issueRest,
    required this.issueNeedsTarget,
    required this.pickerTitle,
    required this.scheduleTitle,
    required this.scheduleEmpty,
    required this.scheduleEmptySub,
    required this.scheduleGenerate,
    required this.scheduleGenerateTitle,
    required this.scheduleGenerateHint,
    required this.scheduleNoOwnPrograms,
    required this.scheduleProgramLabel,
    required this.scheduleFrom,
    required this.scheduleTo,
    required this.scheduleGenerated,
    required this.scheduleCancelEntry,
    required this.scheduleCancelConfirm,
    required this.scheduleKeep,
    required this.scheduleCanceled,
    required this.scheduleWriteFailed,
    required this.scheduleStart,
    required this.scheduleStatusScheduled,
    required this.scheduleStatusCompleted,
    required this.scheduleStatusRestDay,
    required this.scheduleStatusMissed,
    required this.scheduleStatusCanceled,
    required this.schedulePrevious,
    required this.scheduleNext,
    required this.scheduleToday,
    required this.scheduleMonthEmpty,
    required this.scheduleCardioPlanned,
    required this.recordsTitle,
    required this.recordsEmpty,
    required this.recordsEmptySub,
    required this.recordMaxWeight,
    required this.recordE1rm,
    required this.recordMaxBodyweightReps,
    required this.recordEstimatedNote,
    required this.recordSession,
    required this.recordAtReps,
    required this.recordRepsUnit,
    required this.sessionSecondsShort,
    required this.sessionKmShort,
    required this.sessionAddedLoadShort,
    required this.sessionIncompleteSets,
    required this.builderWeekdayLabel,
    required this.issueDayTaken,
    required this.programsReadOnlyChip,
    required this.scheduleStartedFromEntry,
    // Exercise library (mock catalog in P5)
    required this.libraryTitle,
    required this.librarySearchHint,
    required this.libraryEmpty,
    required this.libraryAll,
    required this.groupChest,
    required this.groupBack,
    required this.groupLegs,
    required this.groupShoulders,
    required this.groupArms,
    required this.groupCore,
    required this.groupFullBody,
    required this.typeStrength,
    required this.typeCardio,
    required this.muscleGroupLabel,
    required this.equipmentLabel,
    required this.instructionsLabel,
    required this.difficultyLabel,
    required this.difficultyBeginner,
    required this.difficultyIntermediate,
    required this.difficultyAdvanced,
    required this.libraryAllLevels,
    required this.exerciseAboutLabel,
    required this.primaryMusclesLabel,
    required this.secondaryMusclesLabel,
    required this.commonMistakesLabel,
    required this.safetyNotesLabel,
    required this.exerciseDraftNote,
    required this.exerciseNoGuidance,
    required this.exerciseNoGuidanceHint,
    required this.imageCreditPrefix,
    required this.exerciseVideoLabel,
    required this.exerciseVideoLinkNote,
    required this.copyLink,
    required this.linkCopied,
    required this.exerciseCategoriesLabel,
    required this.muscleLabels,
    // Workout programs
    required this.programsTitle,
    required this.coachTitle,
    required this.coachServiceWorkout,
    required this.coachServiceNutrition,
    required this.coachServiceUntil,
    required this.coachGetWorkout,
    required this.coachGetNutrition,
    required this.servicePlansTitle,
    required this.servicePlansFor,
    required this.servicePlansEmpty,
    required this.servicePlansEmptySub,
    required this.paymentsServiceRow,
    required this.paymentsCoachRow,
    required this.redeemServiceWorkoutSuccess,
    required this.redeemServiceNutritionSuccess,
    required this.redeemServiceSuccessGeneric,
    required this.redeemServiceCoachFallback,
    required this.nutritionPerDay,
    required this.nutritionAvgPerDay,
    required this.coachServiceOpenEnded,
    required this.coachTabWorkout,
    required this.coachTabNutrition,
    required this.coachNutritionPlaceholder,
    required this.nutritionTabCoaches,
    required this.nutritionTabMine,
    required this.nutritionEmptyTitle,
    required this.nutritionEmptyCoachSub,
    required this.nutritionEmptyOwnSub,
    required this.nutritionCreate,
    required this.nutritionCoachGroupFallback,
    required this.nutritionSourceCoach,
    required this.nutritionSourceOwn,
    required this.nutritionHistoryReadOnly,
    required this.nutritionReadOnlyNote,
    required this.nutritionEveryDay,
    required this.nutritionDayTotal,
    required this.nutritionMealTotal,
    required this.nutritionPlanTotal,
    required this.nutritionMacrosHeader,
    required this.nutritionNoMeals,
    required this.nutritionNoDayData,
    required this.nutritionProteinShort,
    required this.nutritionCarbsShort,
    required this.nutritionFatShort,
    required this.nutritionEdit,
    required this.nutritionDeletePlan,
    required this.nutritionDeleteConfirm,
    required this.nutritionDeleted,
    required this.nutritionSaved,
    required this.nutritionWriteFailed,
    required this.nutritionDeleteFailed,
    required this.nutritionBuilderCreateTitle,
    required this.nutritionBuilderEditTitle,
    required this.nutritionSavePlan,
    required this.nutritionTitleLabel,
    required this.nutritionNotesLabel,
    required this.nutritionStartsOn,
    required this.nutritionEndsOn,
    required this.nutritionDateNotSet,
    required this.nutritionClearDate,
    required this.nutritionActiveLabel,
    required this.nutritionDaysSection,
    required this.nutritionModeSpecific,
    required this.nutritionPickDays,
    required this.nutritionMealName,
    required this.nutritionMealTime,
    required this.nutritionAddFood,
    required this.nutritionFoodName,
    required this.nutritionQuantity,
    required this.nutritionUnit,
    required this.nutritionKcalField,
    required this.nutritionProteinField,
    required this.nutritionCarbsField,
    required this.nutritionFatField,
    required this.foodUnitG,
    required this.foodUnitKg,
    required this.foodUnitMl,
    required this.foodUnitL,
    required this.foodUnitPiece,
    required this.foodUnitCup,
    required this.foodUnitTbsp,
    required this.foodUnitTsp,
    required this.foodUnitServing,
    required this.nutIssueTitle,
    required this.nutIssueNotes,
    required this.nutIssueText,
    required this.nutIssueNumber,
    required this.nutIssueTime,
    required this.nutIssueDates,
    required this.nutIssueNoDays,
    required this.nutIssueNoMeals,
    required this.nutIssueNoItems,
    required this.nutIssueTooMany,
    required this.coachCurrentSection,
    required this.coachHistorySection,
    required this.coachProgramsSection,
    required this.coachNoPrograms,
    required this.coachEmptyTitle,
    required this.coachEmptySub,
    required this.coachRolePrimary,
    required this.coachRoleSecondary,
    required this.coachSince,
    required this.coachEndedOn,
    required this.coachStatusEnded,
    required this.coachStatusPending,
    required this.coachStatusRejected,
    required this.coachStatusCancelled,
    required this.homeTodayTitle,
    required this.homeTodayNone,
    required this.homeLatestRecord,
    required this.profileFieldName,
    required this.profileFieldTimezone,
    required this.profileFieldDob,
    required this.profileFieldSex,
    required this.profileFieldHeight,
    required this.profileFieldWeight,
    required this.profileNotSet,
    required this.sexMale,
    required this.sexFemale,
    required this.sexOther,
    required this.sexPreferNot,
    required this.profileNameInvalid,
    required this.profileSaveCta,
    required this.profileSaved,
    required this.profileSaveFailed,
    // Onboarding
    this.onboardingTitle1 = 'DISCIPLINE OVER MOTIVATION',
    this.onboardingDesc1 = 'Consistency is the warrior way. Every repetition brings you closer to peak mastery.',
    this.onboardingTitle2 = 'PRECISION PERFORMANCE',
    this.onboardingDesc2 = 'Targeted programs, calculated rest intervals, and transparent progress analytics.',
    this.onboardingTitle3 = 'ONE MORE REP',
    this.onboardingDesc3 = 'Shatter your limits. True strength is forged when you push past exhaustion.',
    this.onboardingSkip = 'Skip',
    this.onboardingNext = 'Next',
    this.onboardingStart = 'ENTER THE ARENA',
    // Auth expansion
    this.alreadyHaveAccount = 'Already have an account? Sign In',
    // Network failures and unsent-workout restore
    this.networkOfflineTitle = 'No connection',
    this.networkOfflineBody = 'You appear to be offline. Check your internet connection and try again.',
    this.networkTimeoutTitle = 'Taking too long',
    this.networkTimeoutBody = 'The server did not answer in time. Check your connection and try again.',
    this.networkTlsTitle = 'Secure connection failed',
    this.networkTlsBody = 'A secure connection to the server could not be established. Check your network or date and time settings.',
    this.networkBadResponseTitle = 'Unexpected response',
    this.networkBadResponseBody =
        'The server sent a response the app could not read. Try again shortly.',
    this.networkWriteBanner = 'Could not reach the server. Your input is kept; retry when you are back online.',
    this.restoreWorkoutTitle = 'Restore unsent workout?',
    this.restoreWorkoutBody = 'You have an unsent workout for this day. Restore the sets you entered?',
    this.restoreAction = 'Restore',
    this.discardAction = 'Discard',
    this.sessionExpiredMessage =
        'Your session has expired. Please sign in again.',
    this.dontHaveAccount = 'Trainee accounts need activation before use.',
    this.accountAccessTitle = 'ACCOUNT ACCESS',
    this.accountAccessBody = 'New trainees can create an account. Coach and admin accounts are issued by One More Rep.',
    this.homeCompletion = 'Completion',
    this.forgotPasswordLink = 'Forgot Password?',
    this.forgotPasswordTitle = 'RESET PASSWORD',
    this.forgotPasswordSubtitle =
        'Enter your email to receive recovery instructions.',
    this.sendResetLink = 'SEND RESET LINK',
    this.resetSentToast =
        'If the account exists, reset instructions were sent to your email.',
    // Dynamic mood & trainer
    this.homeCompanionPR = 'New Personal Record shattered!',
    this.homeCompanionAchievement = 'Warrior Achievement unlocked!',
    this.homeCompanionWeeklyGoal = 'Weekly target conquered!',
    this.homeCompanionAI = 'Spartan Coach active and analyzing.',
    // AI Trainer, Notifications & Achievements
    this.notificationsTitle = 'NOTIFICATIONS',
    this.notificationsEmpty = 'No new notifications',
    this.notificationsMarkAllRead = 'Mark all read',
    this.achievementsTitle = 'ACHIEVEMENTS',
    this.achievementsUnlockedCount = 'Unlocked',
    this.achievementsEarnedSection = 'EARNED',
    this.achievementsLockedSection = 'IN PROGRESS',
    this.achievementsNoneEarned =
        'No badges earned yet. Complete a workout to earn your first.',
    this.achievementsEmptyTitle = 'No achievements yet',
    this.achievementsEmptySubtitle = 'Badges will appear here as you train.',
    this.achievementsEarnedOn = 'Earned',
    this.achievementsStreakTitle = 'WEEKLY STREAK',
    this.achievementsStreakCurrent = 'Current',
    this.achievementsStreakBest = 'Best',
    this.achievementsWeeks = 'weeks',
    this.achievementsNewBadge = 'New badge earned',
    this.achievementsDismiss = 'Dismiss',
    this.achievementTitles = const {
      'first_workout': 'First Workout',
      'workouts_10': '10 Workouts',
      'workouts_50': '50 Workouts',
      'workouts_100': '100 Workouts',
      'streak_4_weeks': '4-Week Streak',
      'first_pr': 'First Personal Record',
      'prs_10': '10 Personal Records',
    },
    this.achievementDescriptions = const {
      'first_workout': 'Complete your first workout.',
      'workouts_10': 'Complete 10 workouts.',
      'workouts_50': 'Complete 50 workouts.',
      'workouts_100': 'Complete 100 workouts.',
      'streak_4_weeks': 'Hit your weekly training target 4 weeks in a row.',
      'first_pr': 'Set your first personal record.',
      'prs_10': 'Set personal records on 10 different exercises.',
    },
    this.restTimerTitle = 'REST TIMER',
    this.startRest = 'REST',
    this.skipRest = 'SKIP REST',
    this.finishWorkoutCta = 'FINISH WORKOUT',
  });

  final String localeName;

  // Splash
  final String navWorkout;
  final String navNutrition;
  final String navSpartanAi;
  final String navSpartanAiFull;
  final String navProfile;
  final String splashCta;
  final String splashMotto;
  final String splashTagline;

  // Sign-in
  final String signInTitle;
  final String signInSubtitle;
  final String emailLabel;
  final String passwordLabel;
  final String signInButton;
  final String signingIn;
  final String errInvalidEmail;
  final String errPasswordRequired;
  final String errWrongCredentials;

  // Shell
  final String navHome;
  final String navTrain;
  final String navCardio;
  final String navProgress;
  final String navSettings;

  // Home
  final String greetingMorning;
  final String greetingAfternoon;
  final String greetingEvening;
  final String greetingNight;
  final String homeActiveProgram;
  final String homeNoProgram;
  final String homeNoProgramSub;
  final String homeBeginSession;
  final String homeViewProgram;
  final String homeQuickActions;
  final String homeQuickWorkout;
  final String homeQuickCardio;
  final String homeQuickProgress;
  final String homeQuickLibrary;
  final String homeQuickPrograms;
  final String homeWorkoutsSummary;
  final String homeCardioSummary;
  final String homeBodySummary;
  final String homeCompanionIdle;
  final String homeCompanionTraining;
  final String homeCompanionSuccess;
  final String homeCompanionMilestone;
  final String homeNoWorkouts30;
  final String homeNoCardio30;
  final String homeNoBody30;

  // Train
  final String trainTitle;
  final String trainNoAssignments;
  final String trainNoAssignmentsSub;
  final String trainActive;
  final String trainUpcoming;
  final String trainEnded;
  final String trainDays;
  final String trainStarts;
  final String trainEnds;
  final String openProgram;
  final String exercisesCount;
  final String targetSetsShort;
  final String targetRepsShort;
  final String targetWeightShort;
  final String restShort;
  final String dayLabel;
  final String startSession;
  final String workoutPathCoach;
  final String workoutPathPersonal;
  final String workoutCoachHeroTitle;
  final String workoutCoachHeroSub;
  final String workoutPersonalHeroTitle;
  final String workoutPersonalHeroSub;
  final String workoutBadgeCoach;
  final String workoutBadgePersonal;
  final String workoutNoCoachTitle;
  final String workoutNoCoachSub;
  final String workoutNoPlansTitle;
  final String workoutNoPlansSub;
  final String workoutInstructions;
  final String workoutCoachSchedule;
  final String workoutScheduleEmpty;
  final String workoutMyPlans;
  final String workoutMyPlansEmptyTitle;
  final String workoutMyPlansEmptySub;
  final String workoutCreateNew;
  final String workoutStart;
  final String workoutChooseDay;
  final String workoutHistory;
  final String workoutProgressPersonal;
  final String workoutProgressCoach;
  final String workoutStatSessions;
  final String workoutStatVolume;
  final String workoutStatRecords;
  final String sessionHistory;
  final String sessionNotes;
  final String notesHint;
  final String finishSession;
  final String saveDraft;
  final String saveChanges;
  final String editSession;
  final String addSet;
  final String removeSet;
  final String restTimerResting;
  final String restTimerPaused;
  final String restTimerReady;
  final String restTimerDone;
  final String restTimerStart;
  final String restTimerPause;
  final String restTimerResume;
  final String restTimerReset;
  final String restTimerSkip;
  final String restTimerAgain;
  final String restTimerAddTooltip;
  final String restTimerSubTooltip;
  final String restTimerSecondsUnit;
  final String restTimerEdit;
  final String restTimerApply;
  final String restTimerSettingsTitle;
  final String restTimerAutoStart;
  final String restTimerAutoStartHint;
  final String restTimerSound;
  final String restTimerVibration;
  final String restTimerAnnounce;
  final String restTimerPausedAnnounce;
  final String sessionSetsProgress;
  final String setsDoneCount;
  final String setTargetLabel;
  final String setCompletedSemantics;
  final String deleteSession;
  final String deleteSessionConfirm;
  final String sessionsEmpty;
  final String sessionsEmptySub;
  final String sessionStartedAt;
  final String sessionCompletedAt;
  final String completedBadge;
  final String pendingBadge;
  final String noSetsSelected;
  final String saveSessionFailed;

  // Cardio
  final String cardioTitle;
  final String addCardio;
  final String editCardio;
  final String activityType;
  final String activityRun;
  final String activityWalk;
  final String activityCycling;
  final String activitySwimming;
  final String activityRowing;
  final String activityOther;
  final String durationMinutes;
  final String distanceKm;
  final String avgHeartRate;
  final String performedAt;
  final String deleteEntry;
  final String deleteEntryConfirm;
  final String cardioEmpty;
  final String cardioEmptySub;

  // Progress
  final String progressTitle;
  final String range7;
  final String range30;
  final String range90;
  final String range365;
  final String chartBodyWeight;
  final String chartWorkoutVolume;
  final String chartCardioDuration;
  final String trendOver;
  final String trendVsFirstWeek;
  final String trendSteady;
  final String trendNoComparison;
  final String addMeasurement;
  final String editMeasurement;
  final String weightKg;
  final String bodyFatPercentage;
  final String waistCm;
  final String chestCm;
  final String armCm;
  final String measuredOn;
  final String measurementsHeader;
  final String measurementsEmpty;
  final String measurementsEmptySub;
  final String deleteMeasurement;
  final String deleteMeasurementConfirm;

  // Settings
  final String settingsTitle;
  final String languageSection;
  final String languageEnglish;
  final String languageArabic;
  final String apiBaseUrl;
  final String savedNote;
  final String signOut;
  final String signOutConfirm;
  final String aboutSection;
  final String appVersionLabel;
  final String profileNote;

  // Common
  final String ok;
  final String cancel;
  final String delete;
  final String retry;
  final String requiredField;
  final String invalidNumber;
  final String seeAll;
  final String noDataForPeriod;
  final String errorGeneric;
  final String loadingLabel;
  final String today;
  final String last30Days;

  // Profile
  final String profileTitle;
  final String profileJoined;
  final String profileStatsHeader;
  final String profileStatSessions;
  final String profileStatStreak;
  final String profileStatVolume;
  final String profileWeeklyGoalHeader;
  final String profileSessionsShort;
  final String profileGoalsHeader;
  final String profileEditCta;
  final String profileBodyHeader;
  final String profileOpenProgress;
  final String unitCentimeters;
  final String unitYears;

  // Nutrition
  final String nutritionTitle;
  final String nutritionAddMeal;
  final String unitKcal;
  final String unitGrams;

  // Subscriptions / payments / vouchers
  final String subscriptionsTitle;
  final String subscriptionsCurrentHeader;
  final String subscriptionsDaysRemaining;
  final String subscriptionsPlansHeader;
  final String planSelectCta;
  final String settingsAccountSection;
  final String settingsSubscriptionsRow;
  final String paymentsTitle;
  final String paymentsReferenceLabel;
  final String paymentsReferenceHint;
  final String paymentsSubmitCta;
  final String paymentsSubmittedToast;
  final String paymentsInfoNote;
  final String paymentsHistoryHeader;
  final String paymentStatusPending;
  final String paymentStatusApproved;
  final String paymentsPrivacyNote;
  final String voucherSectionHeader;
  final String voucherCodeLabel;
  final String voucherRedeemCta;
  final String voucherInfoNote;
  final String subActiveUntil;
  final String subStatusActive;
  final String subStatusExpired;
  final String subExpiredTitle;
  final String subExpiredBody;
  final String subNoneTitle;
  final String subNoneBody;
  final String subNextStarts;
  final String subDurationDay;
  final String subDurationWeek;
  final String subDurationMonth;
  final String subDurationYear;
  final String plansEmpty;
  final String plansEmptySub;
  final String paymentsAndReceiptsRow;
  final String paymentsMethodsHeader;
  final String paymentMethodVodafoneCash;
  final String paymentMethodBankTransfer;
  final String paymentsPlanLabel;
  final String paymentsPayerLabel;
  final String paymentsAmountLabel;
  final String paymentsAmountInvalid;
  final String paymentsDateLabel;
  final String paymentsDiscountLabel;
  final String paymentsNoDiscount;
  final String paymentsShortField;
  final String paymentsEvidenceNote;
  final String paymentsPriceNote;
  final String paymentsEmpty;
  final String paymentsEmptySub;
  final String paymentStatusRejected;
  final String paymentsReasonLabel;
  final String paymentsThrottled;
  final String paymentsFailed;
  final String paymentsPriceRow;
  final String paymentsFinalRow;
  final String paymentsStatusRow;
  final String paymentsDateRow;
  final String paymentsMethodRow;
  final String receiptsHeader;
  final String receiptsTitle;
  final String receiptsEmpty;
  final String receiptsEmptySub;
  final String receiptTotal;
  final String receiptVoid;
  final String receiptIssued;
  final String redeemEmpty;
  final String redeemSuccess;
  final String redeemInvalid;
  final String redeemThrottled;
  final String redeemNetwork;
  final String subRequiredTitle;
  final String subRequiredBody;
  final String subRequiredCta;
  final String libraryAllCategories;
  final String programsCoachSection;
  final String programsOwnSection;
  final String programsCoachReadOnly;
  final String programsEmpty;
  final String programsEmptySub;
  final String programsOwnEmpty;
  final String programsCreate;
  final String programsInactive;
  final String programsEdit;
  final String programsDeactivate;
  final String programsDeactivateConfirm;
  final String programsReactivate;
  final String programsDeactivated;
  final String programsReactivated;
  final String programsWriteFailed;
  final String programsCardioPlan;
  final String programsSaved;
  final String builderCreateTitle;
  final String builderEditTitle;
  final String builderNameLabel;
  final String builderDescriptionLabel;
  final String builderDaysSection;
  final String builderAddDay;
  final String builderDayNameLabel;
  final String builderDayNameHint;
  final String builderRemove;
  final String builderMoveUp;
  final String builderMoveDown;
  final String builderAddExercise;
  final String builderAddCardio;
  final String builderSave;
  final String builderFixErrors;
  final String builderSetsLabel;
  final String builderRepsMinLabel;
  final String builderRepsMaxLabel;
  final String builderWeightLabel;
  final String builderDurationSecLabel;
  final String builderDurationMinLabel;
  final String builderDistanceLabel;
  final String builderRestLabel;
  final String builderCardioActivity;
  final String builderCardioNotes;
  final String metricWeightReps;
  final String metricBodyweightReps;
  final String metricDuration;
  final String metricDistanceDuration;
  final String issueRequired;
  final String issueNameLength;
  final String issueDayNameLength;
  final String issueTooManyDays;
  final String issueNoExercises;
  final String issueTooManyExercises;
  final String issueTooManyCardio;
  final String issueSets;
  final String issueReps;
  final String issueRepsOrder;
  final String issueWeight;
  final String issueDuration;
  final String issueDistance;
  final String issueRest;
  final String issueNeedsTarget;
  final String pickerTitle;
  final String scheduleTitle;
  final String scheduleEmpty;
  final String scheduleEmptySub;
  final String scheduleGenerate;
  final String scheduleGenerateTitle;
  final String scheduleGenerateHint;
  final String scheduleNoOwnPrograms;
  final String scheduleProgramLabel;
  final String scheduleFrom;
  final String scheduleTo;
  final String scheduleGenerated;
  final String scheduleCancelEntry;
  final String scheduleCancelConfirm;
  final String scheduleKeep;
  final String scheduleCanceled;
  final String scheduleWriteFailed;
  final String scheduleStart;
  final String scheduleStatusScheduled;
  final String scheduleStatusCompleted;
  final String scheduleStatusRestDay;
  final String scheduleStatusMissed;
  final String scheduleStatusCanceled;
  final String schedulePrevious;
  final String scheduleNext;
  final String scheduleToday;
  final String scheduleMonthEmpty;
  final String scheduleCardioPlanned;
  final String recordsTitle;
  final String recordsEmpty;
  final String recordsEmptySub;
  final String recordMaxWeight;
  final String recordE1rm;
  final String recordMaxBodyweightReps;
  final String recordEstimatedNote;
  final String recordSession;
  final String recordAtReps;
  final String recordRepsUnit;
  final String sessionSecondsShort;
  final String sessionKmShort;
  final String sessionAddedLoadShort;
  final String sessionIncompleteSets;
  final String builderWeekdayLabel;
  final String issueDayTaken;
  final String programsReadOnlyChip;
  final String scheduleStartedFromEntry;

  // Exercise library (P5)
  final String libraryTitle;
  final String librarySearchHint;
  final String libraryEmpty;
  final String libraryAll;
  final String groupChest;
  final String groupBack;
  final String groupLegs;
  final String groupShoulders;
  final String groupArms;
  final String groupCore;
  final String groupFullBody;
  final String typeStrength;
  final String typeCardio;
  final String muscleGroupLabel;
  final String equipmentLabel;
  final String instructionsLabel;
  final String difficultyLabel;
  final String difficultyBeginner;
  final String difficultyIntermediate;
  final String difficultyAdvanced;
  final String libraryAllLevels;
  final String exerciseAboutLabel;
  final String primaryMusclesLabel;
  final String secondaryMusclesLabel;
  final String commonMistakesLabel;
  final String safetyNotesLabel;
  final String exerciseDraftNote;
  final String exerciseNoGuidance;
  final String exerciseNoGuidanceHint;
  final String imageCreditPrefix;
  final String exerciseVideoLabel;
  final String exerciseVideoLinkNote;
  final String copyLink;
  final String linkCopied;
  final String exerciseCategoriesLabel;

  /// Localized label per backend `ExerciseMuscle` key.
  final Map<String, String> muscleLabels;

  /// Label for a backend muscle key; falls back to a humanized key.
  String muscle(String key) {
    final label = muscleLabels[key];
    if (label != null) return label;
    final spaced = key.replaceAll('_', ' ');
    return spaced.isEmpty
        ? spaced
        : spaced[0].toUpperCase() + spaced.substring(1);
  }

  // Workout programs
  final String programsTitle;

  final String coachTitle;
  final String coachServiceWorkout;
  final String coachServiceNutrition;
  final String coachServiceUntil;
  final String coachGetWorkout;
  final String coachGetNutrition;
  final String servicePlansTitle;
  final String servicePlansFor;
  final String servicePlansEmpty;
  final String servicePlansEmptySub;
  final String paymentsServiceRow;
  final String paymentsCoachRow;
  final String redeemServiceWorkoutSuccess;
  final String redeemServiceNutritionSuccess;
  final String redeemServiceSuccessGeneric;
  final String redeemServiceCoachFallback;
  final String nutritionPerDay;
  final String nutritionAvgPerDay;
  final String coachServiceOpenEnded;
  final String coachTabWorkout;
  final String coachTabNutrition;
  final String coachNutritionPlaceholder;
  final String nutritionTabCoaches;
  final String nutritionTabMine;
  final String nutritionEmptyTitle;
  final String nutritionEmptyCoachSub;
  final String nutritionEmptyOwnSub;
  final String nutritionCreate;
  final String nutritionCoachGroupFallback;
  final String nutritionSourceCoach;
  final String nutritionSourceOwn;
  final String nutritionHistoryReadOnly;
  final String nutritionReadOnlyNote;
  final String nutritionEveryDay;
  final String nutritionDayTotal;
  final String nutritionMealTotal;
  final String nutritionPlanTotal;
  final String nutritionMacrosHeader;
  final String nutritionNoMeals;
  final String nutritionNoDayData;
  final String nutritionProteinShort;
  final String nutritionCarbsShort;
  final String nutritionFatShort;
  final String nutritionEdit;
  final String nutritionDeletePlan;
  final String nutritionDeleteConfirm;
  final String nutritionDeleted;
  final String nutritionSaved;
  final String nutritionWriteFailed;
  final String nutritionDeleteFailed;
  final String nutritionBuilderCreateTitle;
  final String nutritionBuilderEditTitle;
  final String nutritionSavePlan;
  final String nutritionTitleLabel;
  final String nutritionNotesLabel;
  final String nutritionStartsOn;
  final String nutritionEndsOn;
  final String nutritionDateNotSet;
  final String nutritionClearDate;
  final String nutritionActiveLabel;
  final String nutritionDaysSection;
  final String nutritionModeSpecific;
  final String nutritionPickDays;
  final String nutritionMealName;
  final String nutritionMealTime;
  final String nutritionAddFood;
  final String nutritionFoodName;
  final String nutritionQuantity;
  final String nutritionUnit;
  final String nutritionKcalField;
  final String nutritionProteinField;
  final String nutritionCarbsField;
  final String nutritionFatField;
  final String foodUnitG;
  final String foodUnitKg;
  final String foodUnitMl;
  final String foodUnitL;
  final String foodUnitPiece;
  final String foodUnitCup;
  final String foodUnitTbsp;
  final String foodUnitTsp;
  final String foodUnitServing;
  final String nutIssueTitle;
  final String nutIssueNotes;
  final String nutIssueText;
  final String nutIssueNumber;
  final String nutIssueTime;
  final String nutIssueDates;
  final String nutIssueNoDays;
  final String nutIssueNoMeals;
  final String nutIssueNoItems;
  final String nutIssueTooMany;
  final String coachCurrentSection;
  final String coachHistorySection;
  final String coachProgramsSection;
  final String coachNoPrograms;
  final String coachEmptyTitle;
  final String coachEmptySub;
  final String coachRolePrimary;
  final String coachRoleSecondary;
  final String coachSince;
  final String coachEndedOn;
  final String coachStatusEnded;
  final String coachStatusPending;
  final String coachStatusRejected;
  final String coachStatusCancelled;
  final String homeTodayTitle;
  final String homeTodayNone;
  final String homeLatestRecord;
  final String profileFieldName;
  final String profileFieldTimezone;
  final String profileFieldDob;
  final String profileFieldSex;
  final String profileFieldHeight;
  final String profileFieldWeight;
  final String profileNotSet;
  final String sexMale;
  final String sexFemale;
  final String sexOther;
  final String sexPreferNot;
  final String profileNameInvalid;
  final String profileSaveCta;
  final String profileSaved;
  final String profileSaveFailed;

  // Onboarding
  final String onboardingTitle1;
  final String onboardingDesc1;
  final String onboardingTitle2;
  final String onboardingDesc2;
  final String onboardingTitle3;
  final String onboardingDesc3;
  final String onboardingSkip;
  final String onboardingNext;
  final String onboardingStart;

  // Auth expansion
  final String alreadyHaveAccount;
  final String sessionExpiredMessage;
  final String networkOfflineTitle;
  final String networkOfflineBody;
  final String networkTimeoutTitle;
  final String networkTimeoutBody;
  final String networkTlsTitle;
  final String networkTlsBody;
  final String networkBadResponseTitle;
  final String networkBadResponseBody;
  final String networkWriteBanner;
  final String restoreWorkoutTitle;
  final String restoreWorkoutBody;
  final String restoreAction;
  final String discardAction;
  final String dontHaveAccount;
  final String accountAccessTitle;
  final String accountAccessBody;
  final String homeCompletion;
  final String forgotPasswordLink;
  final String forgotPasswordTitle;
  final String forgotPasswordSubtitle;
  final String sendResetLink;
  final String resetSentToast;

  // Dynamic mood & trainer
  final String homeCompanionPR;
  final String homeCompanionAchievement;
  final String homeCompanionWeeklyGoal;
  final String homeCompanionAI;

  // AI Trainer, Notifications & Achievements
  final String notificationsTitle;
  final String notificationsEmpty;
  final String notificationsMarkAllRead;
  final String achievementsTitle;
  final String achievementsUnlockedCount;
  final String achievementsEarnedSection;
  final String achievementsLockedSection;
  final String achievementsNoneEarned;
  final String achievementsEmptyTitle;
  final String achievementsEmptySubtitle;
  final String achievementsEarnedOn;
  final String achievementsStreakTitle;
  final String achievementsStreakCurrent;
  final String achievementsStreakBest;
  final String achievementsWeeks;
  final String achievementsNewBadge;
  final String achievementsDismiss;
  final Map<String, String> achievementTitles;
  final Map<String, String> achievementDescriptions;

  /// Readable title for an achievement key; unknown keys (a newer server)
  /// are humanised instead of shown raw.
  String achievementTitle(String key) =>
      achievementTitles[key] ?? _humanizeKey(key);

  String? achievementDescription(String key) => achievementDescriptions[key];

  static String _humanizeKey(String key) {
    final words = key.replaceAll('_', ' ').trim();
    return words.isEmpty ? key : words[0].toUpperCase() + words.substring(1);
  }

  final String restTimerTitle;
  final String startRest;
  final String skipRest;
  final String finishWorkoutCta;

  String networkTitle(NetworkFailureKind kind) => switch (kind) {
    NetworkFailureKind.noNetwork ||
    NetworkFailureKind.dnsFailure ||
    NetworkFailureKind.connectionRefused => networkOfflineTitle,
    NetworkFailureKind.connectTimeout ||
    NetworkFailureKind.receiveTimeout => networkTimeoutTitle,
    NetworkFailureKind.tls => networkTlsTitle,
    NetworkFailureKind.badResponse => networkBadResponseTitle,
  };

  /// Actionable body copy (same texts as the snackbars, EN and AR).
  String networkBody(NetworkFailureKind kind) =>
      ConnectionStrings.forLocale(localeName).forKind(kind);

  /// Localized text for an error message string: network fallbacks are
  /// translated, anything else (server messages) passes through.
  String localizedError(String message) {
    final kind = networkKindOfMessage(message);
    if (kind != null) return networkBody(kind);
    return ConnectionStrings.forLocale(localeName).localizeFallback(message);
  }

  static const AppStrings english = _en;
  static const AppStrings arabic = _ar;

  /// Used only when no [AppStringsScope] is installed above a widget. The app
  /// root always installs one (Arabic by default), so this is reached only by
  /// isolated widgets (tests, previews). It intentionally stays English: it is
  /// never user-facing in the running app and keeps isolated widget tests
  /// readable. The user-facing default is [defaultLocale].
  static const AppStrings fallback = _en;

  /// Looks up the strings installed by [AppStringsScope]; without one it uses
  /// [fallback] (English).
  static AppStrings of(BuildContext context) {
    final scope = context.dependOnInheritedWidgetOfExactType<AppStringsScope>();
    return scope?.strings ?? fallback;
  }
}

class AppStringsScope extends InheritedWidget {
  const AppStringsScope({
    required this.strings,
    required super.child,
    super.key,
  });

  final AppStrings strings;

  @override
  bool updateShouldNotify(AppStringsScope oldWidget) =>
      oldWidget.strings != strings;
}

const _en = AppStrings(
  'en',
  navWorkout: 'Workout',
  navNutrition: 'Nutrition',
  navSpartanAi: 'Spartan AI',
  navSpartanAiFull: 'Chat with Spartan AI',
  navProfile: 'Profile',
  splashCta: 'ENTER THE ARENA',
  splashMotto: 'STRENGTH  •  DISCIPLINE  •  PROGRESS',
  splashTagline: 'BUILT THROUGH DISCIPLINE',
  signInTitle: 'WELCOME BACK',
  signInSubtitle: 'Sign in to continue your training.',
  emailLabel: 'EMAIL',
  passwordLabel: 'PASSWORD',
  signInButton: 'SIGN IN',
  signingIn: 'Signing you in…',
  errInvalidEmail: 'Enter a valid email address.',
  errPasswordRequired: 'Enter your password.',
  errWrongCredentials: 'Sign-in failed. Check your credentials and API URL.',
  navHome: 'Home',
  navTrain: 'Train',
  navCardio: 'Cardio',
  navProgress: 'Progress',
  navSettings: 'Settings',
  greetingMorning: 'Good morning',
  greetingAfternoon: 'Good afternoon',
  greetingEvening: 'Good evening',
  greetingNight: 'Hitting it late',
  homeActiveProgram: 'ACTIVE PROGRAM',
  homeNoProgram: 'No active program yet',
  homeNoProgramSub: 'A coach can assign one, or build your own from Workout. Time to sharpen focus.',
  homeBeginSession: 'Begin workout',
  homeViewProgram: 'View program',
  homeQuickActions: 'QUICK ACTIONS',
  homeQuickWorkout: 'Log workout',
  homeQuickCardio: 'Add cardio',
  homeQuickProgress: 'Add measurement',
  homeQuickLibrary: 'Exercise library',
  homeQuickPrograms: 'Programs',
  homeWorkoutsSummary: 'Workouts • 30 days',
  homeCardioSummary: 'Cardio • 30 days',
  homeBodySummary: 'Body weight',
  homeCompanionIdle: 'Ready when you are.',
  homeCompanionTraining: 'Locked in. Keep pushing.',
  homeCompanionSuccess: 'Session complete. Well earned.',
  homeCompanionMilestone: 'New milestone reached!',
  homeNoWorkouts30: 'No workouts in the last 30 days',
  homeNoCardio30: 'No cardio in the last 30 days',
  homeNoBody30: 'No body measurements yet',
  trainTitle: 'Training Programs',
  trainNoAssignments: 'No assignments yet',
  trainNoAssignmentsSub: 'Assigned programs from your coach appear here.',
  trainActive: 'Active',
  trainUpcoming: 'Upcoming',
  trainEnded: 'Ended',
  trainDays: 'days',
  trainStarts: 'Starts',
  trainEnds: 'Ends',
  openProgram: 'Open program',
  exercisesCount: 'exercises',
  targetSetsShort: 'Sets',
  targetRepsShort: 'Reps',
  targetWeightShort: 'kg',
  restShort: 'Rest',
  dayLabel: 'Day',
  startSession: 'Start session',
  workoutPathCoach: 'With a Coach',
  workoutPathPersonal: 'Independent',
  workoutCoachHeroTitle: 'Train With a Coach',
  workoutCoachHeroSub:
      'Plans, instructions and schedule from your assigned coach.',
  workoutPersonalHeroTitle: 'Train Independently',
  workoutPersonalHeroSub: 'Build and run your own plans. No coach needed.',
  workoutBadgeCoach: 'COACH',
  workoutBadgePersonal: 'PERSONAL',
  workoutNoCoachTitle: 'No coach yet',
  workoutNoCoachSub: 'Coaches are assigned by the admin. Once you have one, their plans, instructions and schedule appear here.',
  workoutNoPlansTitle: 'No plans from your coach yet',
  workoutNoPlansSub:
      'Your coach has not assigned a workout plan yet. Pull to refresh later.',
  workoutInstructions: 'Coach instructions',
  workoutCoachSchedule: 'Coach schedule',
  workoutScheduleEmpty:
      'Nothing scheduled by your coach in the next two weeks.',
  workoutMyPlans: 'My Workout Plans',
  workoutMyPlansEmptyTitle: 'No personal plans yet',
  workoutMyPlansEmptySub:
      'Create your first workout plan and start training today.',
  workoutCreateNew: 'Create New Workout',
  workoutStart: 'Start Workout',
  workoutChooseDay: 'Choose a day',
  workoutHistory: 'Workout History',
  workoutProgressPersonal: 'Personal Progress',
  workoutProgressCoach: 'Progress With Your Coach',
  workoutStatSessions: 'Sessions',
  workoutStatVolume: 'Volume',
  workoutStatRecords: 'Records',
  sessionHistory: 'Session history',
  sessionNotes: 'Notes',
  notesHint: 'How did it feel? Any adjustments?',
  finishSession: 'Finish session',
  saveDraft: 'Save in progress',
  saveChanges: 'Save changes',
  editSession: 'Edit session',
  addSet: 'Add set',
  removeSet: 'Remove set',
  restTimerResting: 'Resting',
  restTimerPaused: 'Paused',
  restTimerReady: 'Ready',
  restTimerDone: 'Rest complete',
  restTimerStart: 'Start',
  restTimerPause: 'Pause',
  restTimerResume: 'Resume',
  restTimerReset: 'Reset',
  restTimerSkip: 'Skip',
  restTimerAgain: 'Rest again',
  restTimerAddTooltip: 'Add 15 seconds',
  restTimerSubTooltip: 'Subtract 15 seconds',
  restTimerSecondsUnit: 's',
  restTimerEdit: 'Set duration',
  restTimerApply: 'Apply',
  restTimerSettingsTitle: 'Rest timer settings',
  restTimerAutoStart: 'Auto-start rest timer',
  restTimerAutoStartHint: 'Starts after you complete a set',
  restTimerSound: 'Sound',
  restTimerVibration: 'Vibration',
  restTimerAnnounce: 'Rest, {time} remaining',
  restTimerPausedAnnounce: 'Rest paused, {time} remaining',
  sessionSetsProgress: 'Sets completed',
  setsDoneCount: '{done}/{total} sets',
  setTargetLabel: 'Target: {target}',
  setCompletedSemantics: 'Set {n} completed',
  deleteSession: 'Delete session',
  deleteSessionConfirm:
      'Delete this training session? Logged sets will be removed.',
  sessionsEmpty: 'No sessions yet',
  sessionsEmptySub: 'Start a session from one of your program days.',
  sessionStartedAt: 'Started',
  sessionCompletedAt: 'Completed',
  completedBadge: 'Completed',
  pendingBadge: 'In progress',
  noSetsSelected: 'Log at least one set before saving.',
  saveSessionFailed: 'Could not save session. Try again.',
  cardioTitle: 'Cardio',
  addCardio: 'Add cardio',
  editCardio: 'Edit cardio',
  activityType: 'ACTIVITY',
  activityRun: 'Run',
  activityWalk: 'Walk',
  activityCycling: 'Cycling',
  activitySwimming: 'Swimming',
  activityRowing: 'Rowing',
  activityOther: 'Other',
  durationMinutes: 'DURATION (MINUTES)',
  distanceKm: 'DISTANCE (KM)',
  avgHeartRate: 'AVG HEART RATE',
  performedAt: 'PERFORMED AT',
  deleteEntry: 'Delete entry',
  deleteEntryConfirm: 'Delete this cardio entry?',
  cardioEmpty: 'No cardio logged',
  cardioEmptySub: 'Track your runs, rides and swims to see the full picture.',
  progressTitle: 'Progress',
  range7: '7d',
  range30: '30d',
  range90: '90d',
  range365: '1y',
  chartBodyWeight: 'Body weight',
  chartWorkoutVolume: 'Workout volume',
  chartCardioDuration: 'Cardio duration',
  trendOver: 'over',
  trendVsFirstWeek: 'vs first week',
  trendSteady: 'Steady',
  trendNoComparison: 'Not enough data to compare yet',
  addMeasurement: 'Add measurement',
  editMeasurement: 'Edit measurement',
  weightKg: 'WEIGHT (KG)',
  bodyFatPercentage: 'BODY FAT (%)',
  waistCm: 'WAIST (CM)',
  chestCm: 'CHEST (CM)',
  armCm: 'ARM (CM)',
  measuredOn: 'MEASURED ON',
  measurementsHeader: 'MEASUREMENTS',
  measurementsEmpty: 'No measurements yet',
  measurementsEmptySub:
      'Log your weight and measurements to see trends over time.',
  deleteMeasurement: 'Delete measurement',
  deleteMeasurementConfirm: 'Delete this measurement record?',
  settingsTitle: 'Settings',
  languageSection: 'LANGUAGE',
  languageEnglish: 'English',
  languageArabic: 'العربية',
  apiBaseUrl: 'API base URL',
  savedNote: 'Saved.',
  signOut: 'Sign out',
  signOutConfirm: 'Sign out? Your local session will be discarded.',
  aboutSection: 'ABOUT',
  appVersionLabel: 'One More Rep • Trainee App v1.0 (P5)',
  profileNote: 'Your training data is tied to your One More Rep account.',
  ok: 'OK',
  cancel: 'Cancel',
  delete: 'Delete',
  retry: 'Retry',
  requiredField: 'This field is required.',
  invalidNumber: 'Enter a valid number.',
  seeAll: 'See all',
  noDataForPeriod: 'No data for this period',
  errorGeneric: 'Something went wrong.',
  loadingLabel: 'Loading…',
  today: 'Today',
  last30Days: 'LAST 30 DAYS',
  profileTitle: 'Profile',
  profileJoined: 'Joined',
  profileStatsHeader: 'TRAINING STATS',
  profileStatSessions: 'Sessions completed',
  profileStatStreak: 'Current streak',
  profileStatVolume: 'Volume • 30 days',
  profileWeeklyGoalHeader: 'WEEKLY GOAL',
  profileSessionsShort: 'sessions',
  profileGoalsHeader: 'GOALS SUMMARY',
  profileEditCta: 'Edit profile',
  profileBodyHeader: 'BODY AT A GLANCE',
  profileOpenProgress: 'Open progress',
  unitCentimeters: 'cm',
  unitYears: 'years',
  nutritionTitle: 'Nutrition',
  nutritionAddMeal: 'Add meal',
  unitKcal: 'kcal',
  unitGrams: 'g',
  subscriptionsTitle: 'Subscriptions',
  subscriptionsCurrentHeader: 'CURRENT PLAN',
  subscriptionsDaysRemaining: 'days remaining',
  subscriptionsPlansHeader: 'AVAILABLE PLANS',
  planSelectCta: 'Pay for this plan',
  settingsAccountSection: 'ACCOUNT',
  settingsSubscriptionsRow: 'Subscriptions & payments',
  paymentsTitle: 'Payments',
  paymentsReferenceLabel: 'PAYMENT REFERENCE',
  paymentsReferenceHint: 'Transfer reference number',
  paymentsSubmitCta: 'Submit reference',
  paymentsSubmittedToast: 'Reference recorded — pending admin approval.',
  paymentsInfoNote: 'Payments are never confirmed in this app. An admin reviews every reference before activation.',
  paymentsHistoryHeader: 'PAYMENT HISTORY',
  paymentStatusPending: 'Pending',
  paymentStatusApproved: 'Approved',
  paymentsPrivacyNote: 'Card numbers are never requested or stored.',
  voucherSectionHeader: 'ACTIVATION CODE',
  voucherCodeLabel: 'ACTIVATION CODE',
  voucherRedeemCta: 'Redeem code',
  voucherInfoNote: 'Codes are validated by the server. Entering a code never grants access by itself.',
  subActiveUntil: 'Active until {date}',
  subStatusActive: 'ACTIVE',
  subStatusExpired: 'EXPIRED',
  subExpiredTitle: 'Subscription expired',
  subExpiredBody: 'Your plan ended on {date}. Choose a plan and pay online to keep logging workouts.',
  subNoneTitle: 'No active subscription',
  subNoneBody: 'Choose a plan and pay online to get started.',
  subNextStarts: 'Next plan starts {date}',
  subDurationDay: '{n} day(s)',
  subDurationWeek: '{n} week(s)',
  subDurationMonth: '{n} month(s)',
  subDurationYear: '{n} year(s)',
  plansEmpty: 'No plans are available right now.',
  plansEmptySub: 'Please check back later.',
  paymentsAndReceiptsRow: 'Payments and receipts',
  paymentsMethodsHeader: 'PAYMENT METHOD',
  paymentMethodVodafoneCash: 'Vodafone Cash',
  paymentMethodBankTransfer: 'Bank transfer',
  paymentsPlanLabel: 'PLAN',
  paymentsPayerLabel: 'Sender number or account',
  paymentsAmountLabel: 'Amount you paid',
  paymentsAmountInvalid: 'Enter the amount, e.g. 650 or 650.50',
  paymentsDateLabel: 'Transfer date',
  paymentsDiscountLabel: 'Discount',
  paymentsNoDiscount: 'No discount',
  paymentsShortField: 'Enter at least 3 characters',
  paymentsEvidenceNote: 'Attaching a screenshot is not available in the app yet. The transfer reference is used for review.',
  paymentsPriceNote: 'The final price and any discount are confirmed by the server when you submit.',
  paymentsEmpty: 'No payments yet',
  paymentsEmptySub: 'Submitted payments appear here with their review status.',
  paymentStatusRejected: 'Rejected',
  paymentsReasonLabel: 'Reason',
  paymentsThrottled: 'Too many attempts. Please try again later.',
  paymentsFailed:
      'Could not submit the payment. Check the details and try again.',
  paymentsPriceRow: 'Price',
  paymentsFinalRow: 'Final amount',
  paymentsStatusRow: 'Status',
  paymentsDateRow: 'Date',
  paymentsMethodRow: 'Method',
  receiptsHeader: 'RECEIPTS',
  receiptsTitle: 'Receipt',
  receiptsEmpty: 'No receipts yet',
  receiptsEmptySub: 'A receipt is issued when a payment is approved.',
  receiptTotal: 'Total',
  receiptVoid: 'VOID',
  receiptIssued: 'Issued',
  redeemEmpty: 'Enter your activation code.',
  redeemSuccess: 'Code redeemed. Your subscription is updated.',
  redeemInvalid: 'This code could not be redeemed. Check it and try again.',
  redeemThrottled: 'Too many attempts. Please wait a while and try again.',
  redeemNetwork: 'Could not reach the server. Check your connection.',
  subRequiredTitle: 'Subscription required',
  subRequiredBody: 'Your subscription has expired, so this could not be saved. Renew to keep tracking your training.',
  subRequiredCta: 'View subscription',
  libraryAllCategories: 'All categories',
  programsCoachSection: 'Assigned by your coach',
  programsOwnSection: 'My programs',
  programsCoachReadOnly: 'Read-only. Your coach manages this program.',
  programsEmpty: 'No programs yet',
  programsEmptySub:
      'Create your own program, or wait for your coach to assign one.',
  programsOwnEmpty: 'You have not created any programs yet.',
  programsCreate: 'Create program',
  programsInactive: 'Inactive',
  programsEdit: 'Edit',
  programsDeactivate: 'Deactivate',
  programsDeactivateConfirm:
      'Deactivate this program? Your training history is kept.',
  programsReactivate: 'Reactivate',
  programsDeactivated: 'Program deactivated',
  programsReactivated: 'Program reactivated',
  programsWriteFailed: 'Could not save the program. Please try again.',
  programsCardioPlan: 'Cardio plan',
  programsSaved: 'Program saved',
  builderCreateTitle: 'New program',
  builderEditTitle: 'Edit program',
  builderNameLabel: 'Program name',
  builderDescriptionLabel: 'Description (optional)',
  builderDaysSection: 'Days',
  builderAddDay: 'Add day',
  builderDayNameLabel: 'Day name',
  builderDayNameHint: 'e.g. Push day',
  builderRemove: 'Remove',
  builderMoveUp: 'Move up',
  builderMoveDown: 'Move down',
  builderAddExercise: 'Add exercise',
  builderAddCardio: 'Add cardio',
  builderSave: 'Save program',
  builderFixErrors: 'Please fix the highlighted fields.',
  builderSetsLabel: 'Sets',
  builderRepsMinLabel: 'Min reps',
  builderRepsMaxLabel: 'Max reps',
  builderWeightLabel: 'Weight (kg)',
  builderDurationSecLabel: 'Duration (sec)',
  builderDurationMinLabel: 'Duration (min)',
  builderDistanceLabel: 'Distance (km)',
  builderRestLabel: 'Rest (sec)',
  builderCardioActivity: 'Activity',
  builderCardioNotes: 'Notes',
  metricWeightReps: 'Weight and reps',
  metricBodyweightReps: 'Bodyweight reps',
  metricDuration: 'Duration',
  metricDistanceDuration: 'Distance and duration',
  issueRequired: 'Required',
  issueNameLength: 'Use 2 to 120 characters',
  issueDayNameLength: 'Use 2 to 100 characters',
  issueTooManyDays: 'At most 7 days',
  issueNoExercises: 'Add at least one exercise',
  issueTooManyExercises: 'At most 30 exercises per day',
  issueTooManyCardio: 'At most 5 cardio items per day',
  issueSets: 'Sets must be 1 to 20',
  issueReps: 'Reps must be 1 to 100',
  issueRepsOrder: 'Max reps must be at least min reps',
  issueWeight: 'Weight must be 0 to 1000 kg',
  issueDuration: 'Enter a valid duration',
  issueDistance: 'Enter a valid distance',
  issueRest: 'Rest must be 0 to 3600 sec',
  issueNeedsTarget: 'Enter a duration and/or distance',
  pickerTitle: 'Choose exercise',
  scheduleTitle: 'Schedule',
  scheduleEmpty: 'Nothing scheduled',
  scheduleEmptySub: 'Generate a schedule from one of your programs.',
  scheduleGenerate: 'Generate',
  scheduleGenerateTitle: 'Generate schedule',
  scheduleGenerateHint: 'Pick one of your programs and a range of up to {days} days, starting today or later. Dates follow your account timezone.',
  scheduleNoOwnPrograms:
      'Create your own program first to generate a schedule.',
  scheduleProgramLabel: 'Program',
  scheduleFrom: 'From',
  scheduleTo: 'To',
  scheduleGenerated: 'Schedule generated',
  scheduleCancelEntry: 'Cancel workout',
  scheduleCancelConfirm: 'Cancel this scheduled workout?',
  scheduleKeep: 'Keep',
  scheduleCanceled: 'Workout canceled',
  scheduleWriteFailed: 'Could not update the schedule. Please try again.',
  scheduleStart: 'Start',
  scheduleStatusScheduled: 'Scheduled',
  scheduleStatusCompleted: 'Completed',
  scheduleStatusRestDay: 'Rest day',
  scheduleStatusMissed: 'Missed',
  scheduleStatusCanceled: 'Canceled',
  schedulePrevious: 'Previous month',
  scheduleNext: 'Next month',
  scheduleToday: 'Today',
  scheduleMonthEmpty: 'No entries in this month',
  scheduleCardioPlanned: 'Cardio planned',
  recordsTitle: 'Personal records',
  recordsEmpty: 'No records yet',
  recordsEmptySub: 'Log workout sessions to set your first record.',
  recordMaxWeight: 'Max weight',
  recordE1rm: 'Estimated 1RM',
  recordMaxBodyweightReps: 'Max bodyweight reps',
  recordEstimatedNote: 'Calculated estimate, not a measured lift',
  recordSession: 'Session',
  recordAtReps: 'at {reps} reps',
  recordRepsUnit: 'reps',
  sessionSecondsShort: 'Sec',
  sessionKmShort: 'km',
  sessionAddedLoadShort: '+ kg',
  sessionIncompleteSets:
      'Fill in the required values for each set you want to log.',
  builderWeekdayLabel: 'Weekday',
  issueDayTaken: 'Each day needs a different weekday',
  programsReadOnlyChip: 'Read-only',
  scheduleStartedFromEntry: 'Session logged',
  libraryTitle: 'Exercise Library',
  librarySearchHint: 'Search exercises…',
  libraryEmpty: 'No exercises match your search',
  libraryAll: 'All',
  groupChest: 'Chest',
  groupBack: 'Back',
  groupLegs: 'Legs',
  groupShoulders: 'Shoulders',
  groupArms: 'Arms',
  groupCore: 'Core',
  groupFullBody: 'Full body',
  typeStrength: 'Strength',
  typeCardio: 'Cardio',
  muscleGroupLabel: 'MUSCLE GROUP',
  equipmentLabel: 'EQUIPMENT',
  instructionsLabel: 'INSTRUCTIONS',
  difficultyLabel: 'DIFFICULTY',
  difficultyBeginner: 'Beginner',
  difficultyIntermediate: 'Intermediate',
  difficultyAdvanced: 'Advanced',
  libraryAllLevels: 'All levels',
  exerciseAboutLabel: 'ABOUT',
  primaryMusclesLabel: 'PRIMARY MUSCLES',
  secondaryMusclesLabel: 'SECONDARY MUSCLES',
  commonMistakesLabel: 'COMMON MISTAKES',
  safetyNotesLabel: 'SAFETY NOTES',
  exerciseDraftNote: 'Guidance pending coach review',
  exerciseNoGuidance: 'No guidance yet',
  exerciseNoGuidanceHint: 'Detailed instructions for this exercise are coming.',
  imageCreditPrefix: 'Image credit',
  exerciseVideoLabel: 'VIDEO',
  exerciseVideoLinkNote:
      'Copy this link and open it in your browser to watch the video.',
  copyLink: 'Copy link',
  linkCopied: 'Link copied',
  exerciseCategoriesLabel: 'CATEGORIES',
  muscleLabels: {
    'chest': 'Chest',
    'upper_back': 'Upper back',
    'lats': 'Lats',
    'traps': 'Traps',
    'front_delts': 'Front delts',
    'side_delts': 'Side delts',
    'rear_delts': 'Rear delts',
    'biceps': 'Biceps',
    'triceps': 'Triceps',
    'forearms': 'Forearms',
    'abs': 'Abs',
    'obliques': 'Obliques',
    'lower_back': 'Lower back',
    'glutes': 'Glutes',
    'quads': 'Quads',
    'hamstrings': 'Hamstrings',
    'adductors': 'Adductors',
    'abductors': 'Abductors',
    'calves': 'Calves',
    'hip_flexors': 'Hip flexors',
    'full_body': 'Full body',
    'cardiovascular': 'Cardiovascular',
  },
  programsTitle: 'Workout Programs',
  coachTitle: 'My coaches',
  coachServiceWorkout: 'Workout',
  coachServiceNutrition: 'Nutrition',
  coachServiceUntil: 'until',
  coachGetWorkout: 'Get Workout coaching',
  coachGetNutrition: 'Get Nutrition coaching',
  servicePlansTitle: 'Coaching plans',
  servicePlansFor: 'Plans for {coach}',
  servicePlansEmpty: 'No plans available',
  servicePlansEmptySub:
      'There is no plan for this service right now. Please check again later.',
  paymentsServiceRow: 'Service',
  paymentsCoachRow: 'Coach',
  redeemServiceWorkoutSuccess:
      'Workout coaching with {coach} active until {date}',
  redeemServiceNutritionSuccess:
      'Nutrition coaching with {coach} active until {date}',
  redeemServiceSuccessGeneric:
      'Code redeemed. Your coaching service is active.',
  redeemServiceCoachFallback: 'your coach',
  nutritionPerDay: 'Per day',
  nutritionAvgPerDay: 'Avg / day',
  coachServiceOpenEnded: 'no end date',
  coachTabWorkout: 'Workout',
  coachTabNutrition: 'Nutrition',
  coachNutritionPlaceholder: 'Nutrition plan from your coach will appear here',
  nutritionTabCoaches: 'From my coaches',
  nutritionTabMine: 'My plans',
  nutritionEmptyTitle: 'No nutrition plan yet',
  nutritionEmptyCoachSub: 'Plans written by your coaches will appear here.',
  nutritionEmptyOwnSub: 'Build a plan from your own meals and foods.',
  nutritionCreate: 'Create your own plan',
  nutritionCoachGroupFallback: 'Your coach',
  nutritionSourceCoach: 'Coach plan',
  nutritionSourceOwn: 'My plan',
  nutritionHistoryReadOnly: 'History — read only',
  nutritionReadOnlyNote:
      'This plan was written by your coach and cannot be edited.',
  nutritionEveryDay: 'Every day',
  nutritionDayTotal: 'Day total',
  nutritionMealTotal: 'Meal total',
  nutritionPlanTotal: 'Plan total',
  nutritionMacrosHeader: 'Macros',
  nutritionNoMeals: 'No meals for this day.',
  nutritionNoDayData: 'Nothing planned for this day.',
  nutritionProteinShort: 'P',
  nutritionCarbsShort: 'C',
  nutritionFatShort: 'F',
  nutritionEdit: 'Edit plan',
  nutritionDeletePlan: 'Delete plan',
  nutritionDeleteConfirm:
      'Delete this plan? It will be removed from your list.',
  nutritionDeleted: 'Plan deleted',
  nutritionSaved: 'Plan saved',
  nutritionWriteFailed: 'Could not save the plan. Please try again.',
  nutritionDeleteFailed: 'Could not delete the plan. Please try again.',
  nutritionBuilderCreateTitle: 'New nutrition plan',
  nutritionBuilderEditTitle: 'Edit nutrition plan',
  nutritionSavePlan: 'Save plan',
  nutritionTitleLabel: 'Plan title',
  nutritionNotesLabel: 'Notes',
  nutritionStartsOn: 'Start date',
  nutritionEndsOn: 'End date',
  nutritionDateNotSet: 'Not set',
  nutritionClearDate: 'Clear date',
  nutritionActiveLabel: 'Active plan',
  nutritionDaysSection: 'Days',
  nutritionModeSpecific: 'Specific days',
  nutritionPickDays: 'Pick the days this plan applies to',
  nutritionMealName: 'Meal name',
  nutritionMealTime: 'Time (HH:MM)',
  nutritionAddFood: 'Add food',
  nutritionFoodName: 'Food',
  nutritionQuantity: 'Quantity',
  nutritionUnit: 'Unit',
  nutritionKcalField: 'Calories (kcal)',
  nutritionProteinField: 'Protein (g)',
  nutritionCarbsField: 'Carbs (g)',
  nutritionFatField: 'Fat (g)',
  foodUnitG: 'g',
  foodUnitKg: 'kg',
  foodUnitMl: 'ml',
  foodUnitL: 'l',
  foodUnitPiece: 'piece',
  foodUnitCup: 'cup',
  foodUnitTbsp: 'tbsp',
  foodUnitTsp: 'tsp',
  foodUnitServing: 'serving',
  nutIssueTitle: 'Title must be 2 to 120 characters.',
  nutIssueNotes: 'Notes are too long.',
  nutIssueText: 'Text is too long.',
  nutIssueNumber:
      'Enter a number of 0 or more, within the limit, with at most 2 decimals.',
  nutIssueTime: 'Use the HH:MM format, for example 08:30.',
  nutIssueDates: 'The end date cannot be before the start date.',
  nutIssueNoDays: 'Pick at least one day.',
  nutIssueNoMeals: 'Add at least one meal.',
  nutIssueNoItems: 'Add at least one food.',
  nutIssueTooMany: 'Too many entries.',
  coachCurrentSection: 'Active coaches',
  coachHistorySection: 'Coaching history',
  coachProgramsSection: 'Programs from your coach',
  coachNoPrograms: 'Your coach has not assigned a program yet.',
  coachEmptyTitle: 'No coach assigned',
  coachEmptySub: 'Coaches are assigned by the administrator. You can keep training with your own programs in the meantime.',
  coachRolePrimary: 'Primary coach',
  coachRoleSecondary: 'Secondary coach',
  coachSince: 'Since',
  coachEndedOn: 'Ended',
  coachStatusEnded: 'Ended',
  coachStatusPending: 'Pending',
  coachStatusRejected: 'Rejected',
  coachStatusCancelled: 'Cancelled',
  homeTodayTitle: 'Today\'s workout',
  homeTodayNone: 'Nothing scheduled for today.',
  homeLatestRecord: 'Latest personal record',
  profileFieldName: 'Name',
  profileFieldTimezone: 'Timezone',
  profileFieldDob: 'Date of birth',
  profileFieldSex: 'Sex',
  profileFieldHeight: 'Height (cm)',
  profileFieldWeight: 'Starting weight (kg)',
  profileNotSet: 'Not set',
  sexMale: 'Male',
  sexFemale: 'Female',
  sexOther: 'Other',
  sexPreferNot: 'Prefer not to say',
  profileNameInvalid: 'Name must be 2 to 120 characters.',
  profileSaveCta: 'Save changes',
  profileSaved: 'Profile updated.',
  profileSaveFailed: 'Could not update the profile. Please try again.',
);

const _ar = AppStrings(
  'ar',
  navWorkout: 'التمرين',
  navNutrition: 'التغذية',
  navSpartanAi: 'سبارتان AI',
  navSpartanAiFull: 'تحدث مع سبارتان AI',
  navProfile: 'الملف الشخصي',
  splashCta: 'ادخل الحلبة',
  splashMotto: 'القوة  •  الانضباط  •  التقدم',
  splashTagline: 'مبني بالانضباط',
  signInTitle: 'أهلاً بعودتك',
  signInSubtitle: 'سجّل دخولك لتواصل تدريبك.',
  emailLabel: 'البريد الإلكتروني',
  passwordLabel: 'كلمة المرور',
  signInButton: 'تسجيل الدخول',
  signingIn: 'جارٍ تسجيل الدخول…',
  errInvalidEmail: 'أدخل بريداً إلكترونياً صحيحاً.',
  errPasswordRequired: 'أدخل كلمة المرور.',
  errWrongCredentials: 'فشل تسجيل الدخول. تحقق من بياناتك ومن عنوان الـ API.',
  navHome: 'الرئيسية',
  navTrain: 'التدريب',
  navCardio: 'الكارديو',
  navProgress: 'التقدم',
  navSettings: 'الإعدادات',
  greetingMorning: 'صباح الخير',
  greetingAfternoon: 'مساء الخير',
  greetingEvening: 'طاب مساك',
  greetingNight: 'تتدرب في الوقت المتأخر',
  homeActiveProgram: 'البرنامج النشط',
  homeNoProgram: 'لا يوجد برنامج نشط بعد',
  homeNoProgramSub: 'يمكن للمدرب تعيين برنامج لك، أو أنشئ برنامجك من قسم التمرين. حان وقت التركيز.',
  homeBeginSession: 'ابدأ التدريب',
  homeViewProgram: 'عرض البرنامج',
  homeQuickActions: 'إجراءات سريعة',
  homeQuickWorkout: 'سجّل تمريناً',
  homeQuickCardio: 'أضف كارديو',
  homeQuickProgress: 'أضف قياساً',
  homeQuickLibrary: 'مكتبة التمارين',
  homeQuickPrograms: 'البرامج',
  homeWorkoutsSummary: 'تمارين • ٣٠ يوماً',
  homeCardioSummary: 'كارديو • ٣٠ يوماً',
  homeBodySummary: 'وزن الجسم',
  homeCompanionIdle: 'جاهز متى ما كنت مستعداً.',
  homeCompanionTraining: 'تركيز كامل. واصل الدفع.',
  homeCompanionSuccess: 'اكتمل التمرين. جهود تستحق التقدير.',
  homeCompanionMilestone: 'تم الوصول إلى مستوى جديد!',
  homeNoWorkouts30: 'لا تمارين في آخر ٣٠ يوماً',
  homeNoCardio30: 'لا كارديو في آخر ٣٠ يوماً',
  homeNoBody30: 'لا قياسات جسم بعد',
  trainTitle: 'برامج التدريب',
  trainNoAssignments: 'لا إسنادات بعد',
  trainNoAssignmentsSub: 'تظهر هنا برامجك المُسندة من مدربك.',
  trainActive: 'نشط',
  trainUpcoming: 'قادم',
  trainEnded: 'منتهي',
  trainDays: 'أيام',
  trainStarts: 'يبدأ',
  trainEnds: 'ينتهي',
  openProgram: 'افتح البرنامج',
  exercisesCount: 'تمارين',
  targetSetsShort: 'مجموعات',
  targetRepsShort: 'تكرار',
  targetWeightShort: 'كجم',
  restShort: 'راحة',
  dayLabel: 'يوم',
  startSession: 'ابدأ جلسة',
  workoutPathCoach: 'مع مدرب',
  workoutPathPersonal: 'مستقل',
  workoutCoachHeroTitle: 'تمرّن مع مدرب',
  workoutCoachHeroSub: 'خطط وتعليمات وجدول من مدربك المعيّن.',
  workoutPersonalHeroTitle: 'تمرّن باستقلالية',
  workoutPersonalHeroSub: 'أنشئ خططك الخاصة ونفّذها. لا تحتاج إلى مدرب.',
  workoutBadgeCoach: 'مدرب',
  workoutBadgePersonal: 'شخصي',
  workoutNoCoachTitle: 'لا يوجد مدرب بعد',
  workoutNoCoachSub: 'يعيّن المشرف المدربين. عند تعيين مدرب لك ستظهر خططه وتعليماته وجدوله هنا.',
  workoutNoPlansTitle: 'لا توجد خطط من مدربك بعد',
  workoutNoPlansSub: 'لم يعيّن مدربك خطة تمرين بعد. اسحب للتحديث لاحقاً.',
  workoutInstructions: 'تعليمات المدرب',
  workoutCoachSchedule: 'جدول المدرب',
  workoutScheduleEmpty:
      'لا توجد جلسات مجدولة من مدربك خلال الأسبوعين القادمين.',
  workoutMyPlans: 'خطط تمريني',
  workoutMyPlansEmptyTitle: 'لا توجد خطط شخصية بعد',
  workoutMyPlansEmptySub: 'أنشئ أول خطة تمرين لك وابدأ التمرين اليوم.',
  workoutCreateNew: 'إنشاء تمرين جديد',
  workoutStart: 'ابدأ التمرين',
  workoutChooseDay: 'اختر اليوم',
  workoutHistory: 'سجل التمارين',
  workoutProgressPersonal: 'تقدمي الشخصي',
  workoutProgressCoach: 'التقدم مع مدربك',
  workoutStatSessions: 'الجلسات',
  workoutStatVolume: 'الحجم',
  workoutStatRecords: 'الأرقام القياسية',
  sessionHistory: 'سجل الجلسات',
  sessionNotes: 'ملاحظات',
  notesHint: 'كيف كان حاسسك؟ أي تعديلات؟',
  finishSession: 'إنهاء الجلسة',
  saveDraft: 'حفظ كجلسة جارية',
  saveChanges: 'حفظ التعديلات',
  editSession: 'تعديل الجلسة',
  addSet: 'إضافة مجموعة',
  removeSet: 'حذف مجموعة',
  restTimerResting: 'فترة الراحة',
  restTimerPaused: 'متوقف مؤقتا',
  restTimerReady: 'جاهز',
  restTimerDone: 'انتهت فترة الراحة',
  restTimerStart: 'ابدأ',
  restTimerPause: 'إيقاف مؤقت',
  restTimerResume: 'استئناف',
  restTimerReset: 'إعادة ضبط',
  restTimerSkip: 'تخطي',
  restTimerAgain: 'راحة مرة أخرى',
  restTimerAddTooltip: 'إضافة ١٥ ثانية',
  restTimerSubTooltip: 'خصم ١٥ ثانية',
  restTimerSecondsUnit: 'ث',
  restTimerEdit: 'ضبط المدة',
  restTimerApply: 'تطبيق',
  restTimerSettingsTitle: 'إعدادات مؤقت الراحة',
  restTimerAutoStart: 'تشغيل مؤقت الراحة تلقائيا',
  restTimerAutoStartHint: 'يبدأ بعد إكمال المجموعة',
  restTimerSound: 'الصوت',
  restTimerVibration: 'الاهتزاز',
  restTimerAnnounce: 'الراحة، متبقي {time}',
  restTimerPausedAnnounce: 'الراحة متوقفة، متبقي {time}',
  sessionSetsProgress: 'المجموعات المكتملة',
  setsDoneCount: '{done}/{total} مجموعات',
  setTargetLabel: 'الهدف: {target}',
  setCompletedSemantics: 'المجموعة {n} مكتملة',
  deleteSession: 'حذف الجلسة',
  deleteSessionConfirm: 'حذف جلسة التدريب هذه؟ ستُحذف المجموعات المسجلة.',
  sessionsEmpty: 'لا جلسات بعد',
  sessionsEmptySub: 'ابدأ جلسة من أحد أيام برنامجك.',
  sessionStartedAt: 'بدأت',
  sessionCompletedAt: 'اكتملت',
  completedBadge: 'مكتملة',
  pendingBadge: 'جارية',
  noSetsSelected: 'سجّل مجموعة واحدة على الأقل قبل الحفظ.',
  saveSessionFailed: 'تعذر حفظ الجلسة. حاول مرة أخرى.',
  cardioTitle: 'الكارديو',
  addCardio: 'أضف كارديو',
  editCardio: 'تعديل الكارديو',
  activityType: 'النشاط',
  activityRun: 'جري',
  activityWalk: 'مشي',
  activityCycling: 'دراجة',
  activitySwimming: 'سباحة',
  activityRowing: 'تجديف',
  activityOther: 'أخرى',
  durationMinutes: 'المدة (دقائق)',
  distanceKm: 'المسافة (كم)',
  avgHeartRate: 'متوسط النبض',
  performedAt: 'وقت التمرين',
  deleteEntry: 'حذف السجل',
  deleteEntryConfirm: 'حذف سجل الكارديو هذا؟',
  cardioEmpty: 'لا كارديو مسجل',
  cardioEmptySub: 'تابع جريك ودراجتك وسبحتك لترى الصورة كاملة.',
  progressTitle: 'التقدم',
  range7: '٧ أيام',
  range30: '٣٠ يوماً',
  range90: '٩٠ يوماً',
  range365: 'سنة',
  chartBodyWeight: 'وزن الجسم',
  chartWorkoutVolume: 'حجم التمارين',
  chartCardioDuration: 'مدة الكارديو',
  trendOver: 'خلال',
  trendVsFirstWeek: 'مقارنة بالأسبوع الأول',
  trendSteady: 'مستقر',
  trendNoComparison: 'لا توجد بيانات كافية للمقارنة بعد',
  addMeasurement: 'أضف قياساً',
  editMeasurement: 'تعديل القياس',
  weightKg: 'الوزن (كجم)',
  bodyFatPercentage: 'نسبة الدهون (%)',
  waistCm: 'الخصر (سم)',
  chestCm: 'الصدر (سم)',
  armCm: 'الذراع (سم)',
  measuredOn: 'تاريخ القياس',
  measurementsHeader: 'القياسات',
  measurementsEmpty: 'لا قياسات بعد',
  measurementsEmptySub: 'سجّل وزنك وقياساتك لترى الاتجاه عبر الزمن.',
  deleteMeasurement: 'حذف القياس',
  deleteMeasurementConfirm: 'حذف سجل القياس هذا؟',
  settingsTitle: 'الإعدادات',
  languageSection: 'اللغة',
  languageEnglish: 'English',
  languageArabic: 'العربية',
  apiBaseUrl: 'عنوان الـ API',
  savedNote: 'تم الحفظ.',
  signOut: 'تسجيل الخروج',
  signOutConfirm: 'تسجيل الخروج؟ سيتم إسقاط جلستك المحلية.',
  aboutSection: 'حول التطبيق',
  appVersionLabel: 'One More Rep • تطبيق المتدرب v1.0 (P5)',
  profileNote: 'بيانات تدريبك مرتبطة بحسابك في One More Rep.',
  ok: 'حسناً',
  cancel: 'إلغاء',
  delete: 'حذف',
  retry: 'إعادة المحاولة',
  requiredField: 'هذا الحقل مطلوب.',
  invalidNumber: 'أدخل رقماً صحيحاً.',
  seeAll: 'عرض الكل',
  noDataForPeriod: 'لا بيانات لهذه الفترة',
  errorGeneric: 'حدث خطأ ما.',
  loadingLabel: 'جارٍ التحميل…',
  today: 'اليوم',
  last30Days: 'آخر ٣٠ يوماً',
  profileTitle: 'الملف الشخصي',
  profileJoined: 'انضم في',
  profileStatsHeader: 'إحصائيات التدريب',
  profileStatSessions: 'الجلسات المكتملة',
  profileStatStreak: 'السلسلة الحالية',
  profileStatVolume: 'الحجم • ٣٠ يوماً',
  profileWeeklyGoalHeader: 'الهدف الأسبوعي',
  profileSessionsShort: 'جلسات',
  profileGoalsHeader: 'ملخص الأهداف',
  profileEditCta: 'تعديل الملف الشخصي',
  profileBodyHeader: 'الجسم بنظرة',
  profileOpenProgress: 'افتح التقدم',
  unitCentimeters: 'سم',
  unitYears: 'سنة',
  nutritionTitle: 'التغذية',
  nutritionAddMeal: 'أضف وجبة',
  unitKcal: 'سعرة',
  unitGrams: 'جم',
  subscriptionsTitle: 'الاشتراكات',
  subscriptionsCurrentHeader: 'الخطة الحالية',
  subscriptionsDaysRemaining: 'يوم متبقٍ',
  subscriptionsPlansHeader: 'الخطط المتاحة',
  planSelectCta: 'ادفع لهذه الخطة',
  settingsAccountSection: 'الحساب',
  settingsSubscriptionsRow: 'الاشتراكات والمدفوعات',
  paymentsTitle: 'المدفوعات',
  paymentsReferenceLabel: 'المرجع',
  paymentsReferenceHint: 'رقم مرجع التحويل',
  paymentsSubmitCta: 'إرسال المرجع',
  paymentsSubmittedToast: 'سُجّل المرجع — بانتظار موافقة المدير.',
  paymentsInfoNote:
      'لا يتم تأكيد أي دفعة من هذا التطبيق. يراجع المسؤول كل مرجع قبل التفعيل.',
  paymentsHistoryHeader: 'سجل المدفوعات',
  paymentStatusPending: 'قيد المراجعة',
  paymentStatusApproved: 'مقبول',
  paymentsPrivacyNote: 'لا تُطلب أرقام البطاقات أبداً ولا تُخزّن.',
  voucherSectionHeader: 'رمز التفعيل',
  voucherCodeLabel: 'رمز التفعيل',
  voucherRedeemCta: 'استخدام الرمز',
  voucherInfoNote: 'يتحقق الخادم من الرموز. إدخال الرمز وحده لا يمنح الوصول.',
  subActiveUntil: 'نشط حتى {date}',
  subStatusActive: 'نشط',
  subStatusExpired: 'منتهٍ',
  subExpiredTitle: 'انتهى الاشتراك',
  subExpiredBody: 'انتهت خطتك في {date}. اختر خطة وادفع عبر الإنترنت لمواصلة تسجيل التمارين.',
  subNoneTitle: 'لا يوجد اشتراك نشط',
  subNoneBody: 'اختر خطة وادفع عبر الإنترنت للبدء.',
  subNextStarts: 'تبدأ الخطة التالية في {date}',
  subDurationDay: '{n} يوم',
  subDurationWeek: '{n} أسبوع',
  subDurationMonth: '{n} شهر',
  subDurationYear: '{n} سنة',
  plansEmpty: 'لا توجد خطط متاحة حالياً.',
  plansEmptySub: 'يرجى المراجعة لاحقاً.',
  paymentsAndReceiptsRow: 'المدفوعات والإيصالات',
  paymentsMethodsHeader: 'طريقة الدفع',
  paymentMethodVodafoneCash: 'فودافون كاش',
  paymentMethodBankTransfer: 'تحويل بنكي',
  paymentsPlanLabel: 'الخطة',
  paymentsPayerLabel: 'رقم أو حساب المُرسِل',
  paymentsAmountLabel: 'المبلغ الذي دفعته',
  paymentsAmountInvalid: 'أدخل المبلغ، مثل 650 أو 650.50',
  paymentsDateLabel: 'تاريخ التحويل',
  paymentsDiscountLabel: 'الخصم',
  paymentsNoDiscount: 'بدون خصم',
  paymentsShortField: 'أدخل ٣ أحرف على الأقل',
  paymentsEvidenceNote: 'إرفاق صورة الإيصال غير متاح في التطبيق بعد. يُستخدم مرجع التحويل للمراجعة.',
  paymentsPriceNote: 'يؤكد الخادم السعر النهائي وأي خصم عند الإرسال.',
  paymentsEmpty: 'لا توجد مدفوعات بعد',
  paymentsEmptySub: 'تظهر المدفوعات المرسلة هنا مع حالة المراجعة.',
  paymentStatusRejected: 'مرفوض',
  paymentsReasonLabel: 'السبب',
  paymentsThrottled: 'محاولات كثيرة. يرجى المحاولة لاحقاً.',
  paymentsFailed: 'تعذّر إرسال الدفعة. تحقق من البيانات وأعد المحاولة.',
  paymentsPriceRow: 'السعر',
  paymentsFinalRow: 'المبلغ النهائي',
  paymentsStatusRow: 'الحالة',
  paymentsDateRow: 'التاريخ',
  paymentsMethodRow: 'الطريقة',
  receiptsHeader: 'الإيصالات',
  receiptsTitle: 'الإيصال',
  receiptsEmpty: 'لا توجد إيصالات بعد',
  receiptsEmptySub: 'يُصدر إيصال عند الموافقة على الدفعة.',
  receiptTotal: 'الإجمالي',
  receiptVoid: 'ملغى',
  receiptIssued: 'تاريخ الإصدار',
  redeemEmpty: 'أدخل رمز التفعيل.',
  redeemSuccess: 'تم استخدام الرمز. تم تحديث اشتراكك.',
  redeemInvalid: 'تعذّر استخدام هذا الرمز. تحقق منه وأعد المحاولة.',
  redeemThrottled: 'محاولات كثيرة. يرجى الانتظار قليلاً ثم المحاولة.',
  redeemNetwork: 'تعذّر الوصول إلى الخادم. تحقق من الاتصال.',
  subRequiredTitle: 'الاشتراك مطلوب',
  subRequiredBody:
      'انتهى اشتراكك، لذلك تعذّر الحفظ. جدّد اشتراكك لمواصلة تتبّع تدريبك.',
  subRequiredCta: 'عرض الاشتراك',
  libraryAllCategories: 'كل الفئات',
  programsCoachSection: 'من مدربك',
  programsOwnSection: 'برامجي',
  programsCoachReadOnly: 'للقراءة فقط. مدربك يدير هذا البرنامج.',
  programsEmpty: 'لا توجد برامج بعد',
  programsEmptySub: 'أنشئ برنامجك الخاص، أو انتظر أن يعيّن لك مدربك برنامجاً.',
  programsOwnEmpty: 'لم تنشئ أي برنامج بعد.',
  programsCreate: 'إنشاء برنامج',
  programsInactive: 'غير نشط',
  programsEdit: 'تعديل',
  programsDeactivate: 'إيقاف',
  programsDeactivateConfirm: 'إيقاف هذا البرنامج؟ يبقى سجل تدريبك محفوظاً.',
  programsReactivate: 'إعادة التفعيل',
  programsDeactivated: 'تم إيقاف البرنامج',
  programsReactivated: 'تمت إعادة تفعيل البرنامج',
  programsWriteFailed: 'تعذّر حفظ البرنامج. حاول مرة أخرى.',
  programsCardioPlan: 'خطة الكارديو',
  programsSaved: 'تم حفظ البرنامج',
  builderCreateTitle: 'برنامج جديد',
  builderEditTitle: 'تعديل البرنامج',
  builderNameLabel: 'اسم البرنامج',
  builderDescriptionLabel: 'الوصف (اختياري)',
  builderDaysSection: 'الأيام',
  builderAddDay: 'إضافة يوم',
  builderDayNameLabel: 'اسم اليوم',
  builderDayNameHint: 'مثال: يوم الدفع',
  builderRemove: 'حذف',
  builderMoveUp: 'نقل لأعلى',
  builderMoveDown: 'نقل لأسفل',
  builderAddExercise: 'إضافة تمرين',
  builderAddCardio: 'إضافة كارديو',
  builderSave: 'حفظ البرنامج',
  builderFixErrors: 'يرجى تصحيح الحقول المحددة.',
  builderSetsLabel: 'المجموعات',
  builderRepsMinLabel: 'أقل تكرار',
  builderRepsMaxLabel: 'أعلى تكرار',
  builderWeightLabel: 'الوزن (كجم)',
  builderDurationSecLabel: 'المدة (ثانية)',
  builderDurationMinLabel: 'المدة (دقيقة)',
  builderDistanceLabel: 'المسافة (كم)',
  builderRestLabel: 'الراحة (ثانية)',
  builderCardioActivity: 'النشاط',
  builderCardioNotes: 'ملاحظات',
  metricWeightReps: 'وزن وتكرارات',
  metricBodyweightReps: 'تكرارات بوزن الجسم',
  metricDuration: 'مدة',
  metricDistanceDuration: 'مسافة ومدة',
  issueRequired: 'مطلوب',
  issueNameLength: 'استخدم من ٢ إلى ١٢٠ حرفاً',
  issueDayNameLength: 'استخدم من ٢ إلى ١٠٠ حرف',
  issueTooManyDays: 'الحد الأقصى ٧ أيام',
  issueNoExercises: 'أضف تمريناً واحداً على الأقل',
  issueTooManyExercises: 'الحد الأقصى ٣٠ تمريناً لكل يوم',
  issueTooManyCardio: 'الحد الأقصى ٥ عناصر كارديو لكل يوم',
  issueSets: 'المجموعات من ١ إلى ٢٠',
  issueReps: 'التكرارات من ١ إلى ١٠٠',
  issueRepsOrder: 'يجب ألا يقل الحد الأعلى عن الأدنى',
  issueWeight: 'الوزن من ٠ إلى ١٠٠٠ كجم',
  issueDuration: 'أدخل مدة صحيحة',
  issueDistance: 'أدخل مسافة صحيحة',
  issueRest: 'الراحة من ٠ إلى ٣٦٠٠ ثانية',
  issueNeedsTarget: 'أدخل مدة و/أو مسافة',
  pickerTitle: 'اختر تمريناً',
  scheduleTitle: 'الجدول',
  scheduleEmpty: 'لا يوجد شيء مجدول',
  scheduleEmptySub: 'أنشئ جدولاً من أحد برامجك.',
  scheduleGenerate: 'إنشاء',
  scheduleGenerateTitle: 'إنشاء جدول',
  scheduleGenerateHint: 'اختر أحد برامجك ونطاقاً حتى {days} يوماً، يبدأ اليوم أو لاحقاً. التواريخ حسب المنطقة الزمنية لحسابك.',
  scheduleNoOwnPrograms: 'أنشئ برنامجاً خاصاً أولاً لإنشاء جدول.',
  scheduleProgramLabel: 'البرنامج',
  scheduleFrom: 'من',
  scheduleTo: 'إلى',
  scheduleGenerated: 'تم إنشاء الجدول',
  scheduleCancelEntry: 'إلغاء التمرين',
  scheduleCancelConfirm: 'إلغاء هذا التمرين المجدول؟',
  scheduleKeep: 'إبقاء',
  scheduleCanceled: 'تم إلغاء التمرين',
  scheduleWriteFailed: 'تعذّر تحديث الجدول. حاول مرة أخرى.',
  scheduleStart: 'ابدأ',
  scheduleStatusScheduled: 'مجدول',
  scheduleStatusCompleted: 'مكتمل',
  scheduleStatusRestDay: 'يوم راحة',
  scheduleStatusMissed: 'فائت',
  scheduleStatusCanceled: 'ملغى',
  schedulePrevious: 'الشهر السابق',
  scheduleNext: 'الشهر التالي',
  scheduleToday: 'اليوم',
  scheduleMonthEmpty: 'لا توجد عناصر في هذا الشهر',
  scheduleCardioPlanned: 'كارديو مخطط',
  recordsTitle: 'الأرقام القياسية',
  recordsEmpty: 'لا توجد أرقام قياسية بعد',
  recordsEmptySub: 'سجّل جلسات تمرين لتحقيق أول رقم قياسي.',
  recordMaxWeight: 'أعلى وزن',
  recordE1rm: 'أقصى وزن لتكرار واحد (تقديري)',
  recordMaxBodyweightReps: 'أعلى تكرارات بوزن الجسم',
  recordEstimatedNote: 'تقدير محسوب وليس رفعة مقاسة',
  recordSession: 'الجلسة',
  recordAtReps: 'عند {reps} تكرارات',
  recordRepsUnit: 'تكرار',
  sessionSecondsShort: 'ثانية',
  sessionKmShort: 'كم',
  sessionAddedLoadShort: '+ كجم',
  sessionIncompleteSets: 'أدخل القيم المطلوبة لكل مجموعة تريد تسجيلها.',
  builderWeekdayLabel: 'اليوم من الأسبوع',
  issueDayTaken: 'لكل يوم يجب اختيار يوم مختلف من الأسبوع',
  programsReadOnlyChip: 'للقراءة فقط',
  scheduleStartedFromEntry: 'تم تسجيل الجلسة',
  libraryTitle: 'مكتبة التمارين',
  librarySearchHint: 'ابحث عن تمارين…',
  libraryEmpty: 'لا توجد تمارين مطابقة للبحث',
  libraryAll: 'الكل',
  groupChest: 'الصدر',
  groupBack: 'الظهر',
  groupLegs: 'الأرجل',
  groupShoulders: 'الأكتاف',
  groupArms: 'الذراعان',
  groupCore: 'البطن',
  groupFullBody: 'الجسم كاملاً',
  typeStrength: 'قوة',
  typeCardio: 'كارديو',
  muscleGroupLabel: 'المجموعة العضلية',
  equipmentLabel: 'المعدات',
  instructionsLabel: 'التعليمات',
  difficultyLabel: 'الصعوبة',
  difficultyBeginner: 'مبتدئ',
  difficultyIntermediate: 'متوسط',
  difficultyAdvanced: 'متقدم',
  libraryAllLevels: 'كل المستويات',
  exerciseAboutLabel: 'نبذة',
  primaryMusclesLabel: 'العضلات الأساسية',
  secondaryMusclesLabel: 'العضلات المساعدة',
  commonMistakesLabel: 'أخطاء شائعة',
  safetyNotesLabel: 'ملاحظات السلامة',
  exerciseDraftNote: 'الإرشادات بانتظار مراجعة المدرب',
  exerciseNoGuidance: 'لا توجد إرشادات بعد',
  exerciseNoGuidanceHint: 'تعليمات هذا التمرين التفصيلية قادمة قريباً.',
  imageCreditPrefix: 'مصدر الصورة',
  exerciseVideoLabel: 'الفيديو',
  exerciseVideoLinkNote: 'انسخ هذا الرابط وافتحه في المتصفح لمشاهدة الفيديو.',
  copyLink: 'نسخ الرابط',
  linkCopied: 'تم نسخ الرابط',
  exerciseCategoriesLabel: 'الفئات',
  muscleLabels: {
    'chest': 'الصدر',
    'upper_back': 'أعلى الظهر',
    'lats': 'عضلات الظهر العريضة',
    'traps': 'الترابيس',
    'front_delts': 'الكتف الأمامي',
    'side_delts': 'الكتف الجانبي',
    'rear_delts': 'الكتف الخلفي',
    'biceps': 'البايسبس',
    'triceps': 'الترايسبس',
    'forearms': 'الساعد',
    'abs': 'عضلات البطن',
    'obliques': 'العضلات المائلة',
    'lower_back': 'أسفل الظهر',
    'glutes': 'الأرداف',
    'quads': 'الفخذ الأمامي',
    'hamstrings': 'الفخذ الخلفي',
    'adductors': 'مقرّبات الفخذ',
    'abductors': 'مبعّدات الفخذ',
    'calves': 'السمانة',
    'hip_flexors': 'عضلات ثني الورك',
    'full_body': 'الجسم كاملاً',
    'cardiovascular': 'القلب والأوعية',
  },
  programsTitle: 'برامج التمرين',
  // Onboarding
  onboardingTitle1: 'الانضباط أساس القوة',
  onboardingDesc1: 'الاستمرارية هي عقلية المحارب. كل تكرار يقربك من هدفك.',
  onboardingTitle2: 'أداء احترافي دقيق',
  onboardingDesc2:
      'برامج تدريبية متخصصة، فترات راحة محسوبة، وتحليلات واضحة لتقدمك.',
  onboardingTitle3: 'تكرار إضافي واحد',
  onboardingDesc3: 'اكسر حدودك. القوة الحقيقية تُصنع عندما تتجاوز التعب.',
  onboardingSkip: 'تخطي',
  onboardingNext: 'التالي',
  onboardingStart: 'ادخل الحلبة',
  // Auth
  alreadyHaveAccount: 'لديك حساب بالفعل؟ سجّل الدخول',
  sessionExpiredMessage: 'انتهت صلاحية الجلسة. يرجى تسجيل الدخول مرة أخرى.',
  networkOfflineTitle: 'لا يوجد اتصال',
  networkOfflineBody:
      'يبدو أنك غير متصل بالإنترنت. تحقق من اتصالك وحاول مرة أخرى.',
  networkTimeoutTitle: 'الاستجابة بطيئة',
  networkTimeoutBody:
      'لم يستجب الخادم في الوقت المناسب. تحقق من اتصالك وحاول مرة أخرى.',
  networkTlsTitle: 'فشل الاتصال الآمن',
  networkTlsBody:
      'تعذر إنشاء اتصال آمن بالخادم. تحقق من الشبكة أو إعدادات التاريخ والوقت.',
  networkBadResponseTitle: 'استجابة غير متوقعة',
  networkBadResponseBody:
      'أرسل الخادم استجابة لم يتمكن التطبيق من قراءتها. حاول مجدداً بعد قليل.',
  networkWriteBanner: 'تعذر الوصول إلى الخادم. تم الاحتفاظ بما أدخلته؛ أعد المحاولة عند عودة الاتصال.',
  restoreWorkoutTitle: 'استعادة التمرين غير المرسل؟',
  restoreWorkoutBody:
      'لديك تمرين غير مرسل لهذا اليوم. هل تريد استعادة المجموعات التي أدخلتها؟',
  restoreAction: 'استعادة',
  discardAction: 'تجاهل',
  dontHaveAccount: 'تحتاج حسابات المتدربين إلى التفعيل قبل الاستخدام.',
  accountAccessTitle: 'الوصول إلى الحساب',
  accountAccessBody: 'يمكن للمتدربين الجدد إنشاء حساب. تصدر حسابات المدربين والمسؤولين من One More Rep.',
  homeCompletion: 'الإتمام',
  forgotPasswordLink: 'نسيت كلمة المرور؟',
  forgotPasswordTitle: 'استعادة كلمة المرور',
  forgotPasswordSubtitle: 'أدخل بريدك الإلكتروني لتلقي تعليمات الاستعادة.',
  sendResetLink: 'إرسال رابط الاستعادة',
  resetSentToast:
      'إذا كان الحساب موجوداً، فقد أُرسلت تعليمات الاستعادة إلى بريدك.',
  // Dynamic Spartan
  homeCompanionPR: 'رقم قياسي شخصي جديد!',
  homeCompanionAchievement: 'تم فتح إنجاز محارب جديد!',
  homeCompanionWeeklyGoal: 'تم تحقيق هدف الأسبوع!',
  homeCompanionAI: 'المدرب الذكي نشط وجاهز.',
  // AI, Notifications, Achievements
  notificationsTitle: 'الإشعارات',
  notificationsEmpty: 'لا توجد إشعارات جديدة',
  notificationsMarkAllRead: 'تحديد الكل كمقروء',
  achievementsTitle: 'الإنجازات',
  achievementsUnlockedCount: 'مكتمل',
  achievementsEarnedSection: 'المكتسبة',
  achievementsLockedSection: 'قيد التقدم',
  achievementsNoneEarned:
      'لم تكتسب أي شارة بعد. أكمل تمرينًا لتحصل على أولى شاراتك.',
  achievementsEmptyTitle: 'لا توجد إنجازات بعد',
  achievementsEmptySubtitle: 'ستظهر الشارات هنا مع تقدمك في التمرين.',
  achievementsEarnedOn: 'تم الحصول عليها في',
  achievementsStreakTitle: 'السلسلة الأسبوعية',
  achievementsStreakCurrent: 'الحالية',
  achievementsStreakBest: 'الأفضل',
  achievementsWeeks: 'أسابيع',
  achievementsNewBadge: 'شارة جديدة',
  achievementsDismiss: 'إخفاء',
  achievementTitles: {
    'first_workout': 'أول تمرين',
    'workouts_10': '١٠ تمارين',
    'workouts_50': '٥٠ تمرينًا',
    'workouts_100': '١٠٠ تمرين',
    'streak_4_weeks': 'سلسلة ٤ أسابيع',
    'first_pr': 'أول رقم قياسي شخصي',
    'prs_10': '١٠ أرقام قياسية شخصية',
  },
  achievementDescriptions: {
    'first_workout': 'أكمل أول تمرين لك.',
    'workouts_10': 'أكمل ١٠ تمارين.',
    'workouts_50': 'أكمل ٥٠ تمرينًا.',
    'workouts_100': 'أكمل ١٠٠ تمرين.',
    'streak_4_weeks': 'حقق هدفك التدريبي الأسبوعي ٤ أسابيع متتالية.',
    'first_pr': 'سجّل أول رقم قياسي شخصي.',
    'prs_10': 'سجّل أرقامًا قياسية في ١٠ تمارين مختلفة.',
  },
  restTimerTitle: 'مؤقت الراحة',
  startRest: 'راحة',
  skipRest: 'تخطي الراحة',
  finishWorkoutCta: 'إنهاء التمرين',
  coachTitle: 'مدربيّ',
  coachServiceWorkout: 'التمارين',
  coachServiceNutrition: 'التغذية',
  coachServiceUntil: 'حتى',
  coachGetWorkout: 'احصل على تدريب التمارين',
  coachGetNutrition: 'احصل على إرشاد التغذية',
  servicePlansTitle: 'خطط التدريب',
  servicePlansFor: 'خطط {coach}',
  servicePlansEmpty: 'لا توجد خطط متاحة',
  servicePlansEmptySub: 'لا توجد خطة لهذه الخدمة حالياً. يرجى المحاولة لاحقاً.',
  paymentsServiceRow: 'الخدمة',
  paymentsCoachRow: 'المدرب',
  redeemServiceWorkoutSuccess: 'تدريب التمارين مع {coach} فعّال حتى {date}',
  redeemServiceNutritionSuccess: 'إرشاد التغذية مع {coach} فعّال حتى {date}',
  redeemServiceSuccessGeneric: 'تم استخدام الرمز. خدمة التدريب فعّالة.',
  redeemServiceCoachFallback: 'مدربك',
  nutritionPerDay: 'في اليوم',
  nutritionAvgPerDay: 'المتوسط / اليوم',
  coachServiceOpenEnded: 'بدون تاريخ انتهاء',
  coachTabWorkout: 'التمارين',
  coachTabNutrition: 'التغذية',
  coachNutritionPlaceholder: 'ستظهر هنا خطة التغذية من مدربك',
  nutritionTabCoaches: 'من مدربيّ',
  nutritionTabMine: 'خططي',
  nutritionEmptyTitle: 'لا توجد خطة تغذية بعد',
  nutritionEmptyCoachSub: 'ستظهر هنا الخطط التي يكتبها مدربوك.',
  nutritionEmptyOwnSub: 'ابنِ خطة من وجباتك وأطعمتك.',
  nutritionCreate: 'أنشئ خطتك الخاصة',
  nutritionCoachGroupFallback: 'مدربك',
  nutritionSourceCoach: 'خطة المدرب',
  nutritionSourceOwn: 'خطتي',
  nutritionHistoryReadOnly: 'السجل — للقراءة فقط',
  nutritionReadOnlyNote: 'كتب مدربك هذه الخطة ولا يمكن تعديلها.',
  nutritionEveryDay: 'كل يوم',
  nutritionDayTotal: 'إجمالي اليوم',
  nutritionMealTotal: 'إجمالي الوجبة',
  nutritionPlanTotal: 'إجمالي الخطة',
  nutritionMacrosHeader: 'العناصر الغذائية',
  nutritionNoMeals: 'لا توجد وجبات في هذا اليوم.',
  nutritionNoDayData: 'لا يوجد شيء مخطط لهذا اليوم.',
  nutritionProteinShort: 'ب',
  nutritionCarbsShort: 'ك',
  nutritionFatShort: 'د',
  nutritionEdit: 'تعديل الخطة',
  nutritionDeletePlan: 'حذف الخطة',
  nutritionDeleteConfirm: 'حذف هذه الخطة؟ ستُزال من قائمتك.',
  nutritionDeleted: 'تم حذف الخطة',
  nutritionSaved: 'تم حفظ الخطة',
  nutritionWriteFailed: 'تعذّر حفظ الخطة. حاول مرة أخرى.',
  nutritionDeleteFailed: 'تعذّر حذف الخطة. حاول مرة أخرى.',
  nutritionBuilderCreateTitle: 'خطة تغذية جديدة',
  nutritionBuilderEditTitle: 'تعديل خطة التغذية',
  nutritionSavePlan: 'حفظ الخطة',
  nutritionTitleLabel: 'عنوان الخطة',
  nutritionNotesLabel: 'ملاحظات',
  nutritionStartsOn: 'تاريخ البدء',
  nutritionEndsOn: 'تاريخ الانتهاء',
  nutritionDateNotSet: 'غير محدد',
  nutritionClearDate: 'مسح التاريخ',
  nutritionActiveLabel: 'خطة نشطة',
  nutritionDaysSection: 'الأيام',
  nutritionModeSpecific: 'أيام محددة',
  nutritionPickDays: 'اختر الأيام التي تنطبق عليها الخطة',
  nutritionMealName: 'اسم الوجبة',
  nutritionMealTime: 'الوقت (HH:MM)',
  nutritionAddFood: 'إضافة طعام',
  nutritionFoodName: 'الطعام',
  nutritionQuantity: 'الكمية',
  nutritionUnit: 'الوحدة',
  nutritionKcalField: 'السعرات (kcal)',
  nutritionProteinField: 'البروتين (غ)',
  nutritionCarbsField: 'الكربوهيدرات (غ)',
  nutritionFatField: 'الدهون (غ)',
  foodUnitG: 'جم',
  foodUnitKg: 'كجم',
  foodUnitMl: 'مل',
  foodUnitL: 'لتر',
  foodUnitPiece: 'قطعة',
  foodUnitCup: 'كوب',
  foodUnitTbsp: 'ملعقة كبيرة',
  foodUnitTsp: 'ملعقة صغيرة',
  foodUnitServing: 'حصة',
  nutIssueTitle: 'يجب أن يكون العنوان من ٢ إلى ١٢٠ حرفاً.',
  nutIssueNotes: 'الملاحظات طويلة جداً.',
  nutIssueText: 'النص طويل جداً.',
  nutIssueNumber:
      'أدخل رقماً من ٠ فأكثر ضمن الحد المسموح وبحد أقصى خانتين عشريتين.',
  nutIssueTime: 'استخدم الصيغة HH:MM مثل 08:30.',
  nutIssueDates: 'لا يمكن أن يسبق تاريخ الانتهاء تاريخ البدء.',
  nutIssueNoDays: 'اختر يوماً واحداً على الأقل.',
  nutIssueNoMeals: 'أضف وجبة واحدة على الأقل.',
  nutIssueNoItems: 'أضف طعاماً واحداً على الأقل.',
  nutIssueTooMany: 'عدد العناصر كبير جداً.',
  coachCurrentSection: 'المدربون الحاليون',
  coachHistorySection: 'سجل التدريب',
  coachProgramsSection: 'برامج من مدربك',
  coachNoPrograms: 'لم يعيّن مدربك برنامجاً بعد.',
  coachEmptyTitle: 'لا يوجد مدرب معيّن',
  coachEmptySub: 'يتم تعيين المدربين بواسطة المسؤول. يمكنك مواصلة التدريب على برامجك الخاصة في الأثناء.',
  coachRolePrimary: 'مدرب أساسي',
  coachRoleSecondary: 'مدرب ثانوي',
  coachSince: 'منذ',
  coachEndedOn: 'انتهى في',
  coachStatusEnded: 'منتهية',
  coachStatusPending: 'قيد الانتظار',
  coachStatusRejected: 'مرفوضة',
  coachStatusCancelled: 'ملغاة',
  homeTodayTitle: 'تمرين اليوم',
  homeTodayNone: 'لا يوجد تمرين مجدول اليوم.',
  homeLatestRecord: 'أحدث رقم قياسي',
  profileFieldName: 'الاسم',
  profileFieldTimezone: 'المنطقة الزمنية',
  profileFieldDob: 'تاريخ الميلاد',
  profileFieldSex: 'الجنس',
  profileFieldHeight: 'الطول (سم)',
  profileFieldWeight: 'الوزن الابتدائي (كجم)',
  profileNotSet: 'غير محدد',
  sexMale: 'ذكر',
  sexFemale: 'أنثى',
  sexOther: 'آخر',
  sexPreferNot: 'أفضّل عدم الإفصاح',
  profileNameInvalid: 'يجب أن يتكون الاسم من ٢ إلى ١٢٠ حرفاً.',
  profileSaveCta: 'حفظ التغييرات',
  profileSaved: 'تم تحديث الملف الشخصي.',
  profileSaveFailed: 'تعذّر تحديث الملف الشخصي. حاول مرة أخرى.',
);

/// Supported locales: English (LTR) and Arabic (RTL).
const supportedLocales = [Locale('en'), Locale('ar')];

/// The language used when the user has not chosen one (fresh install) or a
/// saved/requested code is unsupported. Arabic (RTL) is the product default.
const defaultLocale = Locale('ar');
