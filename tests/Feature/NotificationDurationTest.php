<?php

use Filament\Notifications\Notification;

it('los avisos de éxito se cierran antes que los demás', function (): void {
    expect(Notification::make()->success()->toArray()['duration'])->toBe(3000)
        ->and(Notification::make()->danger()->toArray()['duration'])->toBe(6000)
        ->and(Notification::make()->warning()->toArray()['duration'])->toBe(6000);
});

it('un aviso de éxito persistente sigue abierto hasta que se cierra', function (): void {
    expect(Notification::make()->success()->persistent()->toArray()['duration'])->toBe('persistent');
});
