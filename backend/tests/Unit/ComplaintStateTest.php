<?php

namespace tests\Unit;

use app\service\ComplaintState;
use app\service\EightDState;
use PHPUnit\Framework\TestCase;

class ComplaintStateTest extends TestCase
{
    public function testRegistrationCanOnlyBeEditedBeforeReplyOrClosure(): void
    {
        self::assertTrue(ComplaintState::canEdit(ComplaintState::PENDING));
        self::assertTrue(ComplaintState::canEdit(ComplaintState::PROCESSING));
        self::assertFalse(ComplaintState::canEdit(ComplaintState::REPLIED));
        self::assertFalse(ComplaintState::canEdit(ComplaintState::CLOSED));
    }

    public function testReplyAndCloseStatesFollowDocumentedWorkflow(): void
    {
        self::assertTrue(ComplaintState::canReply(ComplaintState::PENDING));
        self::assertTrue(ComplaintState::canReply(ComplaintState::PROCESSING));
        self::assertTrue(ComplaintState::canReply(ComplaintState::REPLIED));
        self::assertFalse(ComplaintState::canReply(ComplaintState::CLOSED));
        self::assertSame(ComplaintState::REPLIED, ComplaintState::replyStatus(false));
        self::assertSame(ComplaintState::CLOSED, ComplaintState::replyStatus(true));
    }

    public function testComplaintRequiringEightDMustWaitForEightDClosure(): void
    {
        self::assertTrue(ComplaintState::canClose(false, null));
        self::assertFalse(ComplaintState::canClose(true, null));
        self::assertFalse(ComplaintState::canClose(true, EightDState::IN_PROGRESS));
        self::assertFalse(ComplaintState::canClose(true, EightDState::REVIEWING));
        self::assertTrue(ComplaintState::canClose(true, EightDState::CLOSED));
    }
}
