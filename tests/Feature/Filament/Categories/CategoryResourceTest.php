<?php

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

beforeEach(function () {
    $this->actingAs(User::factory()->inventoryManager()->create());
});

it('loads the category list', function () {
    $categories = Category::factory()->count(3)->create();

    Livewire::test(ListCategories::class)
        ->assertOk()
        ->assertCanSeeTableRecords($categories);
});

it('creates a category and generates the slug from the name', function () {
    Livewire::test(CreateCategory::class)
        ->fillForm(['name' => 'Robotic Cleaners'])
        ->assertSchemaStateSet(['slug' => 'robotic-cleaners'])
        ->call('create')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(Category::class, [
        'name' => 'Robotic Cleaners',
        'slug' => 'robotic-cleaners',
        'is_active' => true,
    ]);
});

it('validates the category form', function (array $data, array $errors) {
    Category::factory()->create(['slug' => 'taken-slug']);

    Livewire::test(CreateCategory::class)
        ->fillForm([...['name' => 'Filters', 'slug' => 'filters'], ...$data])
        ->call('create')
        ->assertHasFormErrors($errors);
})->with([
    'name is required' => [['name' => null], ['name' => 'required']],
    'slug is required' => [['slug' => null], ['slug' => 'required']],
    'slug must be unique' => [['slug' => 'taken-slug'], ['slug' => 'unique']],
]);

it('edits a category', function () {
    $category = Category::factory()->create(['name' => 'Chemicals']);

    Livewire::test(EditCategory::class, ['record' => $category->id])
        ->fillForm(['name' => 'Pool Chemicals', 'is_active' => false])
        ->call('save')
        ->assertNotified()
        ->assertHasNoFormErrors();

    assertDatabaseHas(Category::class, [
        'id' => $category->id,
        'name' => 'Pool Chemicals',
        'is_active' => false,
    ]);
});

it('deletes an empty category', function () {
    $category = Category::factory()->create();

    Livewire::test(ListCategories::class)
        ->callAction(TestAction::make(DeleteAction::class)->table($category))
        ->assertNotified();

    assertDatabaseMissing(Category::class, ['id' => $category->id]);
});

it('refuses to delete a category that still holds products', function () {
    $category = Category::factory()->create();
    Product::factory()->for($category)->create();

    expect(CategoryResource::canDelete($category))->toBeFalse();

    assertDatabaseHas(Category::class, ['id' => $category->id]);
});
