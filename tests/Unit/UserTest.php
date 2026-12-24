<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    public function test_initials_use_the_first_two_words(): void
    {
        $user = new User(['name' => 'Dian   Sari Utami']);
        $this->assertSame('DS', $user->initials());
    }
}
