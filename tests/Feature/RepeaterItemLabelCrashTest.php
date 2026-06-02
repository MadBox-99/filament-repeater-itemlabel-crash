<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\EditOrder;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Component;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RepeaterItemLabelCrashTest extends TestCase
{
    use RefreshDatabase;

    private function bootPanel(): void
    {
        $this->actingAs(User::factory()->create());
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();
    }

    private function findRepeater(EditOrder $page, string $statePath): Repeater
    {
        foreach ($page->getCachedSchemas() as $schema) {
            if ($found = $this->walk($schema->getComponents(withHidden: true), $statePath)) {
                return $found;
            }
        }

        $this->fail("Repeater [{$statePath}] not found.");
    }

    /** @param  iterable<Component>  $components */
    private function walk(iterable $components, string $statePath): ?Repeater
    {
        foreach ($components as $component) {
            if ($component instanceof Repeater && $component->getStatePath() === $statePath) {
                return $component;
            }

            if ($component instanceof Component) {
                foreach ($component->getChildSchemas(withHidden: true) as $childSchema) {
                    if ($found = $this->walk($childSchema->getComponents(withHidden: true), $statePath)) {
                        return $found;
                    }
                }
            }
        }

        return null;
    }

    /**
     * A Repeater that uses itemLabel() fatally crashes with
     * "Call to a member function getStateSnapshot() on null"
     * when its cached child schemas are stale relative to the raw state.
     *
     * Repeater::getItemLabel() calls getChildSchema($key), which returns null for
     * any key not present in the lazily-cached child schemas (cachedDefaultChildSchemas).
     * That cache is built from getItems() (keyed by the current raw-state item keys),
     * so when the raw state changes during a request after the cache was warmed --
     * e.g. a sibling field's afterStateUpdated() calling $set() on the repeater path,
     * a partial render, or overlapping Livewire requests -- and the cache is not
     * cleared, getChildSchema() returns null and getItemLabel() dereferences it:
     *
     *   'state' => $container->getStateSnapshot(),   // $container is null
     *
     * This test simulates that stale-cache condition (warm cache -> change raw state
     * without clearing it) and shows the fatal error. The fix is to null-guard the
     * snapshot, e.g. `$container?->getStateSnapshot()`, or re-resolve the child schema.
     */
    public function test_get_item_label_crashes_when_child_schema_cache_is_stale(): void
    {
        $this->bootPanel();

        $order = Order::factory()->create([
            'items' => [
                ['name' => 'First item'],
                ['name' => 'Second item'],
            ],
        ]);

        $component = Livewire::test(EditOrder::class, ['record' => $order->getKey()]);

        /** @var EditOrder $page */
        $page = $component->instance();

        $repeater = $this->findRepeater($page, 'data.items');

        // 1. Warm the child-schema cache with the CURRENT item keys (as rendering /
        //    validation does during a normal request).
        $currentKeys = array_keys($repeater->getRawState() ?? []);
        $repeater->getChildSchema($currentKeys[0]);

        // 2. Change the raw state so it contains a key that is NOT in the warmed
        //    cache, WITHOUT clearing the cache (this is what a cross-component
        //    $set() / partial render leaves behind).
        $newKey = 'stale-key';
        $raw = $repeater->getRawState();
        $raw[$newKey] = $raw[$currentKeys[0]];
        data_set($page, $repeater->getStatePath(), $raw);

        // 3. The repeater blade iterates getItems() (recomputed, so it sees $newKey)
        //    and calls $getItemLabel($newKey) for it -> fatal error.
        $this->expectException(\Error::class);
        $this->expectExceptionMessage('Call to a member function getStateSnapshot() on null');

        $repeater->getItemLabel($newKey);
    }
}
