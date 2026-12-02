{{-- Estilos en línea: el panel no compila Tailwind propio, así que solo hay las clases que trae Filament. --}}
<div style="display: grid; gap: 1rem;">
    @foreach ($record->imagenes ?? [] as $imagen)
        @php($url = \Illuminate\Support\Facades\Storage::disk('public')->url($imagen))
        {{-- Se reduce para caber (máx. 16rem de alto y el ancho del modal) sin recortarse ni estirarse; al pulsar se abre a tamaño real. --}}
        <a href="{{ $url }}" target="_blank" rel="noopener" title="Abrir a tamaño real" style="display: flex; justify-content: center;">
            <img
                src="{{ $url }}"
                alt="Captura {{ $loop->iteration }}"
                class="rounded-lg ring-1 ring-gray-950/10 dark:ring-white/10"
                style="display: block; max-width: 100%; max-height: 16rem; width: auto; height: auto; object-fit: contain;"
                loading="lazy"
            />
        </a>
    @endforeach
</div>
