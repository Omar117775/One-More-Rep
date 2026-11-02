<?php

namespace App\Enums\Enums;

enum AuditAction: string
{
    case USER_REGISTERED = 'user.registered';
    case USER_CREATED = 'user.created';
    case USER_SUPER_ADMIN_CREATED = 'user.super_admin_created';
    case USER_ROLES_ASSIGNED = 'user.roles_assigned';
    case USER_STATUS_CHANGED = 'user.status_changed';
    case USER_PASSWORD_CHANGED = 'user.password_changed';
    case USER_FIRST_PASSWORD_SET = 'user.first_password_set';
    case AUTH_PASSWORD_RESET = 'auth.password_reset';
    case COACH_RELATIONSHIP_CREATED = 'coach_relationship.created';
    case COACH_RELATIONSHIP_ASSIGNED = 'coach_relationship.assigned';
    case COACH_RELATIONSHIP_REQUESTED = 'coach_relationship.requested';
    case COACH_RELATIONSHIP_APPROVED = 'coach_relationship.approved';
    case COACH_RELATIONSHIP_REJECTED = 'coach_relationship.rejected';
    case COACH_RELATIONSHIP_CANCELLED = 'coach_relationship.cancelled';
    case COACH_RELATIONSHIP_ENDED = 'coach_relationship.ended';
    case COACH_RELATIONSHIP_DUPLICATE_RESOLVED = 'coach_relationship.duplicate_resolved';
    case BODY_MEASUREMENT_CREATED = 'body_measurement.created';
    case BODY_MEASUREMENT_UPDATED = 'body_measurement.updated';
    case BODY_MEASUREMENT_DELETED = 'body_measurement.deleted';
    case EXERCISE_CREATED = 'exercise.created';
    case EXERCISE_UPDATED = 'exercise.updated';
    case EXERCISE_DELETED = 'exercise.deleted';
    case EXERCISE_REQUEST_SUBMITTED = 'exercise_request.submitted';
    case EXERCISE_REQUEST_APPROVED = 'exercise_request.approved';
    case EXERCISE_REQUEST_REJECTED = 'exercise_request.rejected';
    case WORKOUT_PROGRAM_CREATED = 'workout_program.created';
    case WORKOUT_PROGRAM_UPDATED = 'workout_program.updated';
    case WORKOUT_PROGRAM_DELETED = 'workout_program.deleted';
    case WORKOUT_ASSIGNMENT_CREATED = 'workout_assignment.created';
    case WORKOUT_ASSIGNMENT_ENDED = 'workout_assignment.ended';
    case SCHEDULE_GENERATED = 'schedule.generated';
    case SCHEDULE_ENTRY_CANCELED = 'schedule.entry_canceled';
    case WORKOUT_SESSION_CREATED = 'workout_session.created';
    case WORKOUT_SESSION_UPDATED = 'workout_session.updated';
    case WORKOUT_SESSION_DELETED = 'workout_session.deleted';
    case CARDIO_SESSION_CREATED = 'cardio_session.created';
    case CARDIO_SESSION_UPDATED = 'cardio_session.updated';
    case CARDIO_SESSION_DELETED = 'cardio_session.deleted';
    case SUBSCRIPTION_PLAN_CREATED = 'subscription_plan.created';
    case SUBSCRIPTION_PLAN_UPDATED = 'subscription_plan.updated';
    case SUBSCRIPTION_PLAN_ACTIVATED = 'subscription_plan.activated';
    case SUBSCRIPTION_PLAN_DEACTIVATED = 'subscription_plan.deactivated';
    case SUBSCRIPTION_GRANTED = 'subscription.granted';
    case SUBSCRIPTION_CANCELED = 'subscription.canceled';
    case SUBSCRIPTION_EXPIRED = 'subscription.expired';
    case SUBSCRIPTION_ACTIVATED = 'subscription.activated';
    case PAYMENT_SUBMITTED = 'payment.submitted';
    case PAYMENT_APPROVED = 'payment.approved';
    case PAYMENT_REJECTED = 'payment.rejected';
    case PAYMENT_EVIDENCE_VIEWED = 'payment.evidence_viewed';
    case DISCOUNT_CREATED = 'discount.created';
    case DISCOUNT_REVOKED = 'discount.revoked';
    case DISCOUNT_CONSUMED = 'discount.consumed';
    case RECEIPT_ISSUED = 'receipt.issued';
    case RECEIPT_VOIDED = 'receipt.voided';
    case ACTIVATION_CODE_ISSUED = 'activation_code.issued';
    case ACTIVATION_CODE_REDEEMED = 'activation_code.redeemed';
    case ACTIVATION_CODE_REDEEM_FAILED = 'activation_code.redeem_failed';
    case ACTIVATION_CODE_REVOKED = 'activation_code.revoked';
    case ACTIVATION_CODE_REISSUED = 'activation_code.reissued';
    case ADMIN_USER_VIEWED = 'admin.user_viewed';
    case ADMIN_AUDIT_LOGS_VIEWED = 'admin.audit_logs_viewed';
}
