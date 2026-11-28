<?php

declare(strict_types=1);

namespace App\Modules;

use App\Support\Fmt;
use Carrier\Menu\Module;
use Carrier\Session\Session;
use Carrier\Terminal\Encoding;
use Carrier\Terminal\PipeCodes;
use Carrier\Terminal\Terminal;
use Carrier\Terminal\Widgets\Picker;
use Carrier\Theme\ThemeManager;

/** The caller's own settings: profile, password, theme, menus, terminal. */
final class Settings extends Module
{
    protected string $activity = 'Changing settings';

    private const array BAUD = [0, 300, 1200, 2400, 9600, 14400, 19200, 38400, 57600];

    private const array COLORS = ['auto', 'aixterm', '256', 'rgb'];

    public function __construct(private readonly ThemeManager $themes)
    {
    }

    public function handle(Session $session, Terminal $terminal): void
    {
        $user = $session->user();
        $selected = 0;

        while (true) {
            $baud = (int) $user->setting('baud', 0);
            $items = [
                'location' => ['Location', $user->location ?: '—'],
                'real_name' => ['Real name', $user->realName ?: '—'],
                'email' => ['E-mail', $user->email ?: '—'],
                'password' => ['Password', '********'],
                'theme' => ['Theme', $session->theme()->title()],
                'menu_style' => ['Menus', $user->setting('menu_style', $session->config->menuStyle) === 'hotkey' ? 'Hotkeys + prompt' : 'Lightbar'],
                'encoding' => ['Character set', match ($user->setting('encoding', 'auto')) {
                    'utf8' => 'UTF-8', 'cp437' => 'CP437 (IBM PC)', default => 'Detect (' . $terminal->info->encoding->label() . ')',
                }],
                'colors' => ['Colours', $this->colors($terminal), true],
                'baud' => ['Baud emulation', $baud > 0 ? number_format($baud) . ' bps' : 'Off (full speed)'],
                'available' => ['Pages & chat', $user->setting('available', true) ? 'Accept' : 'Do not disturb'],
            ];

            $this->header($terminal, $session, 'Your settings', 'settings');
            $keys = array_keys($items);
            $rows = array_map(static fn (array $i) => sprintf('  |03%s |15%s', Fmt::cell($i[0], 16), ($i[2] ?? false) ? $i[1] : PipeCodes::escape((string) $i[1])), array_values($items));
            $picker = new Picker($terminal, $rows, 4, count($rows), width: 60, selected: $selected);
            $picked = $picker->run();

            if (! is_int($picked)) {
                return;
            }

            $selected = $picked;
            $field = $keys[$picked];
            $terminal->gotoXY(1, 6 + count($rows))->clearEol();

            match ($field) {
                'location', 'real_name', 'email' => $this->updateField($user, $field, $terminal, $items[$field][0]),
                'password' => $this->password($session, $terminal),
                'theme' => $this->theme($session, $terminal),
                'menu_style' => $user->putSetting('menu_style', $user->setting('menu_style', $session->config->menuStyle) === 'hotkey' ? 'lightbar' : 'hotkey'),
                'encoding' => $user->putSetting('encoding', match ($user->setting('encoding', 'auto')) {
                    'auto' => 'utf8', 'utf8' => 'cp437', default => 'auto',
                }),
                'colors' => $user->putSetting('colors', self::COLORS[(array_search($user->setting('colors', 'auto'), self::COLORS, true) + 1) % count(self::COLORS)]),
                'baud' => $user->putSetting('baud', self::BAUD[(array_search($baud, self::BAUD, true) + 1) % count(self::BAUD)]),
                'available' => $user->putSetting('available', ! $user->setting('available', true)),
            };

            $user->save();

            if ($field === 'encoding' && $user->setting('encoding') === 'auto') {
                $terminal->probe();
            }

            $session->applyPreferences();
            $session->available = (bool) $user->setting('available', true);
        }
    }

    /** The current colour mode, with a dark gray and light gray sample so the caller can judge it. */
    private function colors(Terminal $terminal): string
    {
        $label = ($terminal->info->colorMode === null ? 'Auto: ' : '') . $terminal->colors()->label();

        return PipeCodes::escape($label) . '  |08dark gray|15';
    }

    private function password(Session $session, Terminal $terminal): void
    {
        $user = $session->user();
        $current = $terminal->password('|03Current password |08» |15');

        if (! $user->checkPassword($current)) {
            $terminal->writeln("\r\n|12Wrong password.|07")->pause();

            return;
        }

        $new = $terminal->password("\r\n|03New password |08» |15");
        $again = $terminal->password("\r\n|03Again |08» |15");

        if ($new !== $again || mb_strlen($new) < 6) {
            $terminal->writeln("\r\n|12Passwords don't match or are too short.|07")->pause();

            return;
        }

        $user->setPassword($new);
        $terminal->writeln("\r\n|10Password changed.|07");
        \Amp\delay(0.6);
    }

    private function updateField(\Carrier\Auth\User $user, string $field, Terminal $terminal, string $label): void
    {
        $property = ['real_name' => 'realName'][$field] ?? $field;
        $value = trim((string) $terminal->ask('|03New ' . strtolower($label) . ' |08» |15', $field === 'email' ? 96 : 48, default: (string) $user->{$property}));
        $user->{$property} = $value === '' ? null : $value;
    }

    private function theme(Session $session, Terminal $terminal): void
    {
        $themes = $this->themes->all();
        $current = $session->theme()->name;

        foreach ($themes as $i => $theme) {
            $terminal->writeln(sprintf('  |15%d |07%s |08%s%s', $i + 1, Fmt::cell($theme->title(), 20), PipeCodes::escape((string) $theme->get('description', '')), $theme->name === $current ? ' |10(current)' : ''));
        }

        $choice = (int) $terminal->ask("\r\n|03Theme |08» |15", 2, allow: '0-9');

        if (isset($themes[$choice - 1])) {
            $session->user()->putSetting('theme', $themes[$choice - 1]->name);
        }
    }
}
