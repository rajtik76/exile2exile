<?php

use App\Support\GameEra;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * poe2-toolkit item-extractor 2.0 keys a unique by the name the game shows (Words.Text2)
 * in place of its internal name (Words.Text). Plans of the live era that name a unique by
 * its internal name, as an equipped item or an inline {{unique:id|name}} token, move to
 * the new key. Plans of older eras keep theirs: their archived data still uses them.
 */
return new class extends Migration
{
    /**
     * Internal name => in-game name, item-extractor 2.0's `internalName` on 1.0.0.5.3.
     *
     * @var array<string, string>
     */
    private const array RENAMED = [
        'Brynabas' => 'Byrnabas',
        'Sekhema\'s Resolve Cold' => 'Eshtera\'s Path',
        'Horns of Bynden' => 'Horns of Brynden',
        'Infernoclasp' => 'Molten Tenet',
        'Aerisvane\'s Wings' => 'Pledge of Absolution',
        'Husk of Dreams' => 'Reverie',
        'Sekhema\'s Resolve Fire' => 'Safrin\'s Resolve',
        'Splinter of Loratta' => 'Splinter of Lorrata',
        'Kingsguard' => 'The Biting Gale',
        'The Immortan' => 'The Road Warrior',
        'The Dancing Mirage' => 'Vow of Naoma',
        'Sekhema\'s Resolve Lightning' => 'Zaida\'s Longevity',
    ];

    public function up(): void
    {
        $eras = app(GameEra::class);

        DB::table('build_plans')->orderBy('id')->each(function (object $plan) use ($eras): void {
            if (! $eras->isLive($plan->game_patch)) {
                return;
            }

            $data = json_decode((string) $plan->data, true);

            if (! is_array($data)) {
                return;
            }

            $renamed = $this->rename($data);

            if ($renamed !== $data) {
                DB::table('build_plans')->where('id', $plan->id)->update(['data' => json_encode($renamed, JSON_THROW_ON_ERROR)]);
            }
        });
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @return array<array-key, mixed>
     */
    private function rename(array $node): array
    {
        if (($node['type'] ?? null) === 'unique' && is_string($node['id'] ?? null)) {
            $node['id'] = $this->renamedId($node['id']);
        }

        if (($node['base']['type'] ?? null) === 'unique' && is_string($node['name'] ?? null)) {
            $node['name'] = self::RENAMED[$node['name']] ?? $node['name'];
        }

        foreach ($node as $key => $value) {
            if (is_array($value)) {
                $node[$key] = $this->rename($value);
            } elseif (is_string($value) && str_contains($value, '{{unique:')) {
                $node[$key] = $this->renameTokens($value);
            }
        }

        return $node;
    }

    /** A unique id is its name, or "Name, Base" for a name on more than one base. */
    private function renamedId(string $id): string
    {
        foreach (self::RENAMED as $old => $new) {
            if ($id === $old || str_starts_with($id, $old.', ')) {
                return $new.substr($id, strlen($old));
            }
        }

        return $id;
    }

    private function renameTokens(string $text): string
    {
        return (string) preg_replace_callback(
            '/\{\{unique:([^|{}]+)\|([^{}]*)\}\}/',
            fn (array $match): string => '{{unique:'.$this->renamedId($match[1]).'|'.(self::RENAMED[$match[2]] ?? $match[2]).'}}',
            $text,
        );
    }
};
