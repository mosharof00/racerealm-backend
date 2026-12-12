<?php

namespace App\Enums;

enum NotificationType: string
{
    case NewParticipantRegistrations = 'new_participant_registrations';
    case EventCompletionUpdate = 'event_completion_update';
    case PaymentNotification = 'payment_notification';
    case CertificateGeneration = 'certificate_generation';
    case CommunityActivity = 'community_activity';
    case Participant = 'participant';
    case Organizer = 'organizer';
}
