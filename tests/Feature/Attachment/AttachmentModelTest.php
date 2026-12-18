<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use RefactorCircus\Heckler\Domains\Attachment\Enums\ScanStatus;
use RefactorCircus\Heckler\Domains\Attachment\Models\AttachmentModel;
use RefactorCircus\Heckler\Domains\Attachment\Policies\AttachmentPolicy;
use RefactorCircus\Heckler\Support\Tables;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;
use RefactorCircus\Keystone\Testing\FakePermissions;

/*
 * The attachment model (criteria 8 and 10): its table, lifecycle events,
 * factory states, pruning on `retention.attachment_days` and policy.
 */

/**
 * An attachment of the given age with its file on the disk.
 */
function attachmentAged(int $days, string $reportId = '01jfz0000000000000000000aa'): AttachmentModel
{
    $attachment = AttachmentModel::factory()->create(['report_id' => $reportId, 'created_at' => Carbon::now()->subDays($days)]);
    Storage::disk('local')->put($attachment->path, 'bytes');

    return $attachment;
}

it('lives in the configured table with its columns cast', function (): void {
    $attachment = AttachmentModel::factory()->create();

    expect($attachment->getTable())->toBe(Tables::name('attachments'))
        ->and($attachment->getTable())->toBe('heckler_attachments')
        ->and($attachment->id)->toMatch('/^[0-9a-z]{26}$/')
        ->and($attachment->fresh()?->scan_status)->toBe(ScanStatus::Pending)
        ->and($attachment->fresh()?->size)->toBe(2048)
        ->and($attachment->isImage())->toBeTrue();
});

it('starts pending when nothing says otherwise', function (): void {
    $attachment = new AttachmentModel;

    expect($attachment->scan_status)->toBe(ScanStatus::Pending);
});

it('fires an event for every lifecycle hook', function (): void {
    $hooks = [];
    Event::listen(ModelLifecycleEvent::class, function (ModelLifecycleEvent $event) use (&$hooks): void {
        $hooks[] = $event->hook();
    });

    $attachment = AttachmentModel::factory()->create();
    $attachment->update(['scan_status' => ScanStatus::Clean]);
    AttachmentModel::query()->findOrFail($attachment->id)->replicate();
    $attachment->delete();

    expect(array_values(array_unique($hooks)))->toEqualCanonicalizing([
        'creating', 'created', 'saving', 'saved', 'updating', 'updated', 'retrieved', 'replicating', 'deleting', 'deleted',
    ]);
});

it('has clean and infected factory states', function (): void {
    expect(AttachmentModel::factory()->clean()->create()->scan_status)->toBe(ScanStatus::Clean)
        ->and(AttachmentModel::factory()->infected()->create()->scan_status)->toBe(ScanStatus::Infected)
        ->and(AttachmentModel::factory()->clean()->create()->scanned_at)->not->toBeNull();
});

it('prunes attachments and their files after attachment_days', function (): void {
    Storage::fake('local');
    config(['heckler.retention.attachment_days' => 30]);
    $old = attachmentAged(31);
    $recent = attachmentAged(29);

    $this->artisan('model:prune', ['--model' => [AttachmentModel::class]])->assertSuccessful();

    expect(AttachmentModel::query()->pluck('id')->all())->toBe([$recent->id]);
    Storage::disk('local')->assertMissing($old->path);
    Storage::disk('local')->assertExists($recent->path);
});

it('keeps every attachment when attachment_days is null', function (): void {
    Storage::fake('local');
    config(['heckler.retention.attachment_days' => null]);
    $old = attachmentAged(4000);

    expect((new AttachmentModel)->pruneAll())->toBe(0)
        ->and(AttachmentModel::query()->count())->toBe(1);
    Storage::disk('local')->assertExists($old->path);
});

it('prunes every attachment at once when attachment_days is 0', function (): void {
    Storage::fake('local');
    config(['heckler.retention.attachment_days' => 0]);
    attachmentAged(0);
    attachmentAged(1);

    expect((new AttachmentModel)->pruneAll(chunkSize: 1))->toBe(2)
        ->and(AttachmentModel::query()->count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBeEmpty();
});

it('purges the attachments a query matches, files and rows', function (): void {
    Storage::fake('local');
    $gone = [attachmentAged(0, '01jfz00000000000000000gone'), attachmentAged(0, '01jfz00000000000000000gone')];
    $kept = attachmentAged(0, '01jfz00000000000000000kept');

    $count = AttachmentModel::purge(AttachmentModel::query()->where('report_id', '01jfz00000000000000000gone'), chunkSize: 1);

    expect($count)->toBe(2)
        ->and(AttachmentModel::query()->pluck('id')->all())->toBe([$kept->id]);
    Storage::disk('local')->assertMissing($gone[0]->path);
    Storage::disk('local')->assertMissing($gone[1]->path);
    Storage::disk('local')->assertExists($kept->path);
});

it('is guarded by the policy in heckler.policies', function (): void {
    expect(config('heckler.policies')[AttachmentModel::class])->toBe(AttachmentPolicy::class)
        ->and(Gate::getPolicyFor(AttachmentModel::class))->toBeInstanceOf(AttachmentPolicy::class);
});

it('serves an attachment to view-any holders, and an infected one to nobody', function (): void {
    $permissions = FakePermissions::install();
    $admin = admin(permissions: $permissions);
    $member = member(permissions: $permissions);
    $clean = AttachmentModel::factory()->clean()->create();
    $unscanned = AttachmentModel::factory()->create(['scan_status' => ScanStatus::Unscanned]);
    $infected = AttachmentModel::factory()->infected()->create();

    expect(Gate::forUser($admin)->allows('view', $clean))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $unscanned))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('view', $infected))->toBeFalse()
        ->and(Gate::forUser($admin)->allows('viewAny', AttachmentModel::class))->toBeTrue()
        ->and(Gate::forUser($member)->allows('view', $clean))->toBeFalse()
        ->and(Gate::forUser($member)->allows('viewAny', AttachmentModel::class))->toBeFalse();
});
