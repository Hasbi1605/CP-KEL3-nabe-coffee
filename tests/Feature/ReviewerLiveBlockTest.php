<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReviewerLiveBlockTest extends TestCase
{
    public function test_reviewer_live_block_fixture(): void
    {
        // Sengaja salah untuk membuktikan reviewer live memberi blocker dan tidak merge.
        $this->assertSame('nabe', 'bukan-nabe');
    }
}
