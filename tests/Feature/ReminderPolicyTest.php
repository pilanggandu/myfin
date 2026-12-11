<?php

namespace Tests\Feature;

use App\Models\Reminder;
use App\Models\Space;
use App\Models\User;
use App\Policies\ReminderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReminderPolicyTest extends TestCase
{
    use RefreshDatabase;

    private ReminderPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new ReminderPolicy;
    }

    public function test_owner_and_active_member_can_manage_their_own_reminder_only_in_its_space(): void
    {
        $owner = User::factory()->create();
        $otherMember = User::factory()->create();
        $outsider = User::factory()->create();

        $sharedSpace = Space::create([
            'name' => 'Ruang Keluarga',
            'type' => 'shared',
            'owner_id' => $owner->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $sharedSpace->members()->attach($owner->id, ['role' => 'owner', 'status' => 'active']);
        $sharedSpace->members()->attach($otherMember->id, ['role' => 'member', 'status' => 'active']);

        $otherSpace = Space::create([
            'name' => 'Ruang Kedua Owner',
            'type' => 'personal',
            'owner_id' => $owner->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $otherSpace->members()->attach($owner->id, ['role' => 'owner', 'status' => 'active']);

        $reminder = Reminder::create([
            'space_id' => $sharedSpace->id,
            'user_id' => $owner->id,
            'title' => 'Bayar Kartu Kredit',
            'type' => 'bill_payment',
            'channel' => 'email',
            'frequency' => 'monthly',
            'is_active' => true,
        ]);

        $this->assertTrue($this->policy->viewAny($owner));
        $this->assertTrue($this->policy->create($owner));
        $this->assertTrue($this->policy->view($owner, $reminder));
        $this->assertTrue($this->policy->update($owner, $reminder));
        $this->assertTrue($this->policy->delete($owner, $reminder));

        // Member lain di space bersama tetap tidak boleh mengubah reminder personal milik user lain
        $this->assertFalse($this->policy->view($otherMember, $reminder));
        $this->assertFalse($this->policy->update($otherMember, $reminder));
        $this->assertFalse($this->policy->delete($otherMember, $reminder));

        // Pihak luar space tidak diizinkan
        $this->assertFalse($this->policy->view($outsider, $reminder));
        $this->assertFalse($this->policy->update($outsider, $reminder));
        $this->assertFalse($this->policy->delete($outsider, $reminder));

        // Pemilik yang sedang berada pada konteks space aktif lain tidak boleh mengubah reminder space berbeda
        app()->instance('currentSpace', $otherSpace);
        $this->assertFalse($this->policy->update($owner, $reminder));
        $this->assertFalse($this->policy->delete($owner, $reminder));
    }

    public function test_inactive_space_member_cannot_access_reminder(): void
    {
        $owner = User::factory()->create();

        $space = Space::create([
            'name' => 'Ruang Personal',
            'type' => 'personal',
            'owner_id' => $owner->id,
            'timezone' => 'Asia/Jakarta',
        ]);
        $space->members()->attach($owner->id, ['role' => 'owner', 'status' => 'invited']);

        $reminder = Reminder::create([
            'space_id' => $space->id,
            'user_id' => $owner->id,
            'title' => 'Pengingat Internal',
            'type' => 'custom',
            'channel' => 'email',
            'frequency' => 'once',
            'is_active' => true,
        ]);

        $this->assertFalse($this->policy->view($owner, $reminder));
        $this->assertFalse($this->policy->update($owner, $reminder));
        $this->assertFalse($this->policy->delete($owner, $reminder));
    }
}
