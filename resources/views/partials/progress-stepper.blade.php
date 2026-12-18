@php
    $reactive = $reactive ?? false;
    $initialStates = $initialStates ?? [
        1 => 'current',
        2 => 'upcoming',
        3 => 'upcoming',
        4 => 'upcoming',
    ];
    $targets = $targets ?? [];
    $steps = [
        1 => [
            'title' => 'Agenda',
            'desc' => 'Judul, lokasi, & poin pembahasan',
        ],
        2 => [
            'title' => 'Audio',
            'desc' => 'Rekam atau unggah rekaman',
        ],
        3 => [
            'title' => 'Draft',
            'desc' => 'Tinjau dan edit hasil AI',
        ],
        4 => [
            'title' => 'Final',
            'desc' => 'Tanda tangan & unduh dokumen',
        ],
    ];
@endphp

<nav aria-label="Progres penyusunan notulensi" class="app-panel px-4 py-4 sm:px-6 sm:py-5 no-print print:hidden">
    <ol class="grid grid-cols-1 md:grid-cols-4">
        @foreach ($steps as $num => $step)
            @php
                $state = $initialStates[$num] ?? 'upcoming';
                $prevState = $initialStates[$num - 1] ?? 'upcoming';
                $target = $targets[$num] ?? null;
                $isClickable = $state === 'completed' || $state === 'current';

                $circleClasses = match ($state) {
                    'completed' => 'bg-emerald-600 text-white shadow-xs group-hover:bg-emerald-700 group-hover:scale-105',
                    'current' => 'bg-[#701A1E] text-white ring-4 ring-[#701A1E]/20 shadow-sm group-hover:scale-105',
                    default => 'bg-slate-100 text-slate-400 border border-slate-200',
                };

                $titleClasses = match ($state) {
                    'completed' => 'font-bold text-slate-900 group-hover:text-emerald-700',
                    'current' => 'font-extrabold text-[#701A1E]',
                    default => 'font-semibold text-slate-400',
                };

                $descClasses = match ($state) {
                    'completed' => 'text-slate-500',
                    'current' => 'text-slate-600',
                    default => 'text-slate-400',
                };
            @endphp

            <li class="relative pb-5 last:pb-0 md:pb-0">
                @if ($num < 4)
                    @if ($reactive)
                        <span aria-hidden="true"
                              :class="stepState({{ $num }}) === 'completed' ? 'bg-emerald-500' : 'bg-slate-200'"
                              class="md:hidden absolute left-5 top-10 bottom-0 w-0.5 -translate-x-1/2 transition-colors duration-200"></span>
                    @else
                        <span aria-hidden="true"
                              class="md:hidden absolute left-5 top-10 bottom-0 w-0.5 -translate-x-1/2 transition-colors duration-200 {{ $state === 'completed' ? 'bg-emerald-500' : 'bg-slate-200' }}"></span>
                    @endif
                @endif

                @if ($num > 1)
                    @if ($reactive)
                        <span aria-hidden="true"
                              :class="stepState({{ $num - 1 }}) === 'completed' ? 'bg-emerald-500' : 'bg-slate-200'"
                              class="hidden md:block absolute top-5 left-0 right-1/2 h-0.5 -translate-y-1/2 transition-colors duration-200"></span>
                    @else
                        <span aria-hidden="true"
                              class="hidden md:block absolute top-5 left-0 right-1/2 h-0.5 -translate-y-1/2 transition-colors duration-200 {{ $prevState === 'completed' ? 'bg-emerald-500' : 'bg-slate-200' }}"></span>
                    @endif
                @endif

                @if ($num < 4)
                    @if ($reactive)
                        <span aria-hidden="true"
                              :class="stepState({{ $num }}) === 'completed' ? 'bg-emerald-500' : 'bg-slate-200'"
                              class="hidden md:block absolute top-5 left-1/2 right-0 h-0.5 -translate-y-1/2 transition-colors duration-200"></span>
                    @else
                        <span aria-hidden="true"
                              class="hidden md:block absolute top-5 left-1/2 right-0 h-0.5 -translate-y-1/2 transition-colors duration-200 {{ $state === 'completed' ? 'bg-emerald-500' : 'bg-slate-200' }}"></span>
                    @endif
                @endif

                @if ($reactive)
                    <button type="button"
                            @click="goToStep({{ $num }})"
                            :disabled="!isStepClickable({{ $num }})"
                            :aria-current="stepState({{ $num }}) === 'current' ? 'step' : null"
                            :class="isStepClickable({{ $num }}) ? 'cursor-pointer' : 'cursor-default'"
                            class="group relative z-10 flex w-full items-start gap-3 text-left focus:outline-none md:flex-col md:items-center md:gap-2 md:px-2 md:text-center">
                        <span class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 transition-all duration-200"
                              :class="{
                                  'bg-emerald-600 text-white shadow-xs group-hover:bg-emerald-700 group-hover:scale-105': stepState({{ $num }}) === 'completed',
                                  'bg-[#701A1E] text-white ring-4 ring-[#701A1E]/20 shadow-sm group-hover:scale-105': stepState({{ $num }}) === 'current',
                                  'bg-slate-100 text-slate-400 border border-slate-200': stepState({{ $num }}) === 'upcoming'
                              }">
                            <svg x-show="stepState({{ $num }}) === 'completed'"
                                 @if ($state !== 'completed') x-cloak @endif
                                 class="w-5 h-5"
                                 fill="none"
                                 stroke="currentColor"
                                 viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                            </svg>
                            <span x-show="stepState({{ $num }}) !== 'completed'"
                                  @if ($state === 'completed') x-cloak @endif
                                  :class="stepState({{ $num }}) === 'current' ? 'text-sm font-extrabold' : 'text-sm font-bold'">{{ $num }}</span>
                        </span>

                        <span class="min-w-0 pt-0.5 md:pt-0">
                            <span class="block text-sm leading-tight transition-colors"
                                  :class="{
                                      'font-bold text-slate-900 group-hover:text-emerald-700': stepState({{ $num }}) === 'completed',
                                      'font-extrabold text-[#701A1E]': stepState({{ $num }}) === 'current',
                                      'font-semibold text-slate-400': stepState({{ $num }}) === 'upcoming'
                                  }">{{ $step['title'] }}</span>
                            <span class="mt-0.5 block text-xs leading-snug transition-colors"
                                  :class="{
                                      'text-slate-500': stepState({{ $num }}) === 'completed',
                                      'text-slate-600': stepState({{ $num }}) === 'current',
                                      'text-slate-400': stepState({{ $num }}) === 'upcoming'
                                  }">{{ $step['desc'] }}</span>
                        </span>
                    </button>
                @elseif ($isClickable && $target)
                    <a href="{{ $target }}"
                       @if ($state === 'current') aria-current="step" @endif
                       class="group relative z-10 flex w-full items-start gap-3 text-left focus:outline-none md:flex-col md:items-center md:gap-2 md:px-2 md:text-center">
                        <span class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 transition-all duration-200 {{ $circleClasses }}">
                            @if ($state === 'completed')
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>
                                </svg>
                            @else
                                <span class="text-sm font-extrabold">{{ $num }}</span>
                            @endif
                        </span>

                        <span class="min-w-0 pt-0.5 md:pt-0">
                            <span class="block text-sm leading-tight transition-colors {{ $titleClasses }}">{{ $step['title'] }}</span>
                            <span class="mt-0.5 block text-xs leading-snug transition-colors {{ $descClasses }}">{{ $step['desc'] }}</span>
                        </span>
                    </a>
                @else
                    <div aria-disabled="true"
                         class="relative z-10 flex w-full items-start gap-3 text-left md:flex-col md:items-center md:gap-2 md:px-2 md:text-center">
                        <span class="w-10 h-10 rounded-full flex items-center justify-center shrink-0 transition-all duration-200 {{ $circleClasses }}">
                            <span class="text-sm font-bold">{{ $num }}</span>
                        </span>

                        <span class="min-w-0 pt-0.5 md:pt-0">
                            <span class="block text-sm leading-tight {{ $titleClasses }}">{{ $step['title'] }}</span>
                            <span class="mt-0.5 block text-xs leading-snug {{ $descClasses }}">{{ $step['desc'] }}</span>
                        </span>
                    </div>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
