<?php

namespace Tests\Feature;

use App\Enums\PropertyType;
use App\Enums\Role;
use App\Enums\UnitStatus;
use App\Filament\RelationManagers\CommissionRulesRelationManager;
use App\Filament\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\Owners\Pages\EditOwner;
use App\Filament\Resources\Owners\Pages\ViewOwner;
use App\Filament\Resources\Properties\Pages\CreateProperty;
use App\Filament\Resources\Properties\Pages\EditProperty;
use App\Filament\Resources\Properties\Pages\ListProperties;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Owner;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class PropertyTest extends TestCase
{
    use RefreshDatabase;

    private function login(Role $role): User
    {
        // Phiên mới cho mỗi người dùng, giống mở trình duyệt khác.
        $this->flushSession();
        $user = User::factory()->role($role)->create();
        $this->actingAs($user);

        return $user;
    }

    private function form(array $extra = []): array
    {
        return [
            'owner_id' => Owner::factory()->create()->id, 'type' => PropertyType::Nha, 'name' => 'Nhà A',
            'address' => 'Dương Đông', 'area_m2' => 120.5, 'desired_term_months' => 36, ...$extra,
        ];
    }

    public function test_house_gets_one_unit_and_boarding_house_gets_its_rooms(): void
    {
        $this->login(Role::VanHanh);

        Livewire::test(CreateProperty::class)->fillForm($this->form())->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateProperty::class)
            ->fillForm($this->form(['type' => PropertyType::NhaTro, 'name' => 'Trọ B']))
            ->fillForm(['rooms' => 8])
            ->call('create')->assertHasNoFormErrors();

        $this->assertSame(['Toàn bộ'], Property::where('name', 'Nhà A')->sole()->units->pluck('name')->all());
        $rooms = Property::where('name', 'Trọ B')->sole()->units;
        $this->assertCount(8, $rooms);
        $this->assertSame('Phòng 8', $rooms->last()->name);
        $this->assertSame(UnitStatus::Trong, $rooms->last()->status);
    }

    public function test_boarding_house_needs_a_room_count(): void
    {
        $this->login(Role::VanHanh);

        Livewire::test(CreateProperty::class)
            ->fillForm($this->form(['type' => PropertyType::NhaTro]))
            ->call('create')->assertHasFormErrors(['rooms' => 'required']);
        $this->assertSame(0, Property::count());
    }

    public function test_owner_of_a_property_cannot_be_changed_by_editing(): void
    {
        $this->login(Role::GiamDoc);
        $property = Property::factory()->create();

        Livewire::test(EditProperty::class, ['record' => $property->id])
            ->fillForm(['owner_id' => Owner::factory()->create()->id, 'name' => 'Tên mới'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame($property->owner_id, $property->refresh()->owner_id);
        $this->assertSame('Tên mới', $property->name);
    }

    public function test_pages_follow_roles(): void
    {
        $property = Property::factory()->create();
        $expected = [ // xem, tạo, sửa
            [Role::GiamDoc, 200, 200, 200], [Role::VanHanh, 200, 200, 200], [Role::KeToan, 200, 403, 403], [Role::ChuNha, 403, 403, 403],
        ];

        foreach ($expected as [$role, $view, $create, $edit]) {
            $this->login($role);
            foreach (["tai-san/{$property->id}", "chu-nha/{$property->owner_id}"] as $path) {
                $base = strtok($path, '/');
                $this->get("/quan-tri/{$base}")->assertStatus($view);
                $this->get("/quan-tri/{$path}")->assertStatus($view);
                $this->get("/quan-tri/{$base}/create")->assertStatus($create);
                $this->get("/quan-tri/{$path}/edit")->assertStatus($edit);
            }
        }
    }

    public function test_bank_account_visibility_and_editing(): void
    {
        $owner = Owner::factory()->create(['bank_account' => 'STK-GIA-LAP']);

        $this->login(Role::VanHanh);
        Livewire::test(EditOwner::class, ['record' => $owner->id])
            ->assertFormFieldHidden('bank_account')->assertDontSee('STK-GIA-LAP')
            ->fillForm(['name' => 'Tên khác'])->set('data.bank_account', 'STK-DOI-TRAI-PHEP')
            ->call('save')->assertHasNoFormErrors();
        $this->assertSame('STK-GIA-LAP', $owner->refresh()->bank_account);
        $this->assertSame('Tên khác', $owner->name);
        $this->assertStringNotContainsString('STK-GIA-LAP', $this->get("/quan-tri/chu-nha/{$owner->id}/edit")->getContent());

        $this->login(Role::KeToan);
        Livewire::test(ViewOwner::class, ['record' => $owner->id])->assertFormSet(['bank_account' => 'STK-GIA-LAP']);

        $this->login(Role::GiamDoc);
        Livewire::test(EditOwner::class, ['record' => $owner->id])
            ->assertFormSet(['bank_account' => 'STK-GIA-LAP'])
            ->fillForm(['bank_account' => 'STK-MOI'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('STK-MOI', $owner->refresh()->bank_account);
        $this->assertStringNotContainsString('STK', AuditLog::all()->toJson());
    }

    public function test_only_director_sets_rates_from_the_screen(): void
    {
        $property = Property::factory()->create();
        $args = ['ownerRecord' => $property, 'pageClass' => EditProperty::class];

        $this->login(Role::VanHanh);
        Livewire::test(CommissionRulesRelationManager::class, $args)->assertTableActionHidden('create');

        $director = $this->login(Role::GiamDoc);
        Livewire::test(CommissionRulesRelationManager::class, $args)
            ->callTableAction('create', data: ['kind' => 'cho_thue', 'percent' => 101, 'effective_from' => today()->toDateString()])
            ->assertHasTableActionErrors(['percent'])
            ->setTableActionData(['percent' => 7.5])
            ->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->travel(1)->days();
        Livewire::test(CommissionRulesRelationManager::class, $args)
            ->callTableAction('create', data: ['kind' => 'cho_thue', 'inherit' => true, 'effective_from' => today()->toDateString()])
            ->assertHasNoTableActionErrors();

        $rules = $property->commissionRules()->orderBy('id')->get();
        $this->assertSame(['7.50', null], $rules->pluck('percent')->all());
        $this->assertSame($director->id, $rules->first()->created_by);
    }

    public function test_property_list_shows_rates_without_extra_queries(): void
    {
        $this->login(Role::GiamDoc);
        Property::factory()->count(12)->create();

        Livewire::test(ListProperties::class)->assertOk()->assertSee('chưa cài / chưa cài / chưa cài');
    }

    public function test_documents_are_private(): void
    {
        Storage::fake(Document::DISK);
        $this->login(Role::VanHanh);
        $property = Property::factory()->create();
        $args = ['ownerRecord' => $property, 'pageClass' => EditProperty::class];

        Livewire::test(DocumentsRelationManager::class, $args)
            ->callTableAction('create', data: ['kind' => 'uy_quyen', 'title' => 'Ủy quyền', 'path' => UploadedFile::fake()->create('a.exe', 10, 'application/x-msdownload')])
            ->assertHasTableActionErrors(['path']);
        Livewire::test(DocumentsRelationManager::class, $args)
            ->callTableAction('create', data: ['kind' => 'uy_quyen', 'title' => 'Ủy quyền', 'path' => UploadedFile::fake()->image('uy-quyen.png')])
            ->assertHasNoTableActionErrors();

        $document = Document::sole();
        $this->assertSame('uy-quyen.png', $document->original_name);
        Storage::disk(Document::DISK)->assertExists($document->path);

        $url = $document->temporaryUrl();
        $this->get($url)->assertOk();
        $this->get("/giay-to/{$document->id}")->assertForbidden();
        Livewire::test(DocumentsRelationManager::class, $args)->assertTableActionHidden('delete', $document);

        $this->login(Role::ChuNha);
        $this->get($url)->assertForbidden();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect('/');

        $this->login(Role::GiamDoc);
        $this->travel(31)->minutes();
        $this->get($url)->assertForbidden();
        Livewire::test(DocumentsRelationManager::class, $args)->callTableAction('delete', $document);
        $this->assertSame(0, Document::count());
    }
}
