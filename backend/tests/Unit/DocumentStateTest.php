<?php

namespace tests\Unit;

use app\service\DocumentState;
use PHPUnit\Framework\TestCase;

class DocumentStateTest extends TestCase
{
    public function testDocumentFollowsDraftReviewEffectiveObsoleteFlow(): void
    {
        self::assertTrue(DocumentState::canTransition(DocumentState::DRAFT, DocumentState::REVIEW));
        self::assertTrue(DocumentState::canTransition(DocumentState::REVIEW, DocumentState::EFFECTIVE));
        self::assertTrue(DocumentState::canTransition(DocumentState::EFFECTIVE, DocumentState::OBSOLETE));
        self::assertFalse(DocumentState::canTransition(DocumentState::DRAFT, DocumentState::EFFECTIVE));
        self::assertFalse(DocumentState::canTransition(DocumentState::OBSOLETE, DocumentState::DRAFT));
    }

    public function testOnlyDraftDocumentCanEditContent(): void
    {
        self::assertTrue(DocumentState::canEdit(DocumentState::DRAFT));
        self::assertFalse(DocumentState::canEdit(DocumentState::REVIEW));
        self::assertFalse(DocumentState::canEdit(DocumentState::EFFECTIVE));
        self::assertFalse(DocumentState::canEdit(DocumentState::OBSOLETE));
    }
}
