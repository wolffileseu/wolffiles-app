{{-- Partner Sidebar - Auto-Scrolling per Group, mit Finger/Maus verschiebbar --}}
@php
    $allPartners = \App\Models\PartnerLink::where('is_active', true)->orderBy('sort_order')->get();

    $groupLabels = [
        'clan' => __('site.clans_communities'),
        'mod' => __('site.mods'),
        'other' => __('site.links'),
        'server' => __('site.servers'),
        'community' => __('site.communities'),
    ];

    $partnerGroups = $allPartners->groupBy('group');
@endphp

@if($allPartners->isNotEmpty())
    <div class="space-y-6">
        @foreach($partnerGroups as $groupKey => $partners)
            <div class="bg-gray-800/50 rounded-lg border border-gray-700 py-4 px-4">
                <h3 class="text-sm font-bold text-amber-400 uppercase tracking-wider text-center mb-4">
                    {{ $groupLabels[$groupKey] ?? ucfirst($groupKey) }}
                </h3>

                @if($partners->count() <= 4)
                    <div class="flex justify-center items-center flex-wrap gap-4">
                        @foreach($partners as $partner)
                            <a href="{{ $partner->url }}" target="_blank" rel="noopener noreferrer"
                               class="opacity-80 hover:opacity-100 transition-opacity" title="{{ $partner->name }}">
                                @if($partner->image)
                                    <img loading="lazy" src="{{ Str::startsWith($partner->image, 'http') ? $partner->image : Storage::disk('s3')->url($partner->image) }}"
                                         alt="{{ $partner->name }}" class="h-10 max-w-[160px] object-contain">
                                @else
                                    <span class="text-gray-400 text-sm bg-gray-700 px-3 py-1.5 rounded hover:bg-gray-600">{{ $partner->name }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @else
                    <div class="overflow-hidden relative select-none cursor-grab"
                         style="touch-action: pan-y"
                         x-data="{
                            paused: false, dragging: false, hold: false, moved: false,
                            pos: 0, startX: 0, startPos: 0, timer: null,
                            wrap(p) { const half = this.$refs.track.scrollWidth / 2; if (!half) return p; p = p % half; return p > 0 ? p - half : p; },
                            init() {
                                const track = this.$refs.track;
                                track.innerHTML = track.innerHTML + track.innerHTML;
                                const speed = 0.4;
                                const animate = () => {
                                    if (!this.paused && !this.dragging && !this.hold) {
                                        this.pos = this.wrap(this.pos - speed);
                                    }
                                    track.style.transform = `translateX(${this.pos}px)`;
                                    requestAnimationFrame(animate);
                                };
                                requestAnimationFrame(animate);
                                const move = (e) => {
                                    if (!this.dragging) return;
                                    const dx = e.clientX - this.startX;
                                    if (Math.abs(dx) > 6) this.moved = true;
                                    this.pos = this.wrap(this.startPos + dx);
                                };
                                const up = () => {
                                    if (!this.dragging) return;
                                    this.dragging = false;
                                    this.$el.classList.remove('cursor-grabbing');
                                    this.hold = true;
                                    clearTimeout(this.timer);
                                    this.timer = setTimeout(() => this.hold = false, 2000);
                                };
                                window.addEventListener('pointermove', move, { passive: true });
                                window.addEventListener('pointerup', up);
                                window.addEventListener('pointercancel', up);
                            },
                            down(e) {
                                if (e.button !== undefined && e.button !== 0) return;
                                this.dragging = true; this.moved = false;
                                this.startX = e.clientX; this.startPos = this.pos;
                                this.$el.classList.add('cursor-grabbing');
                            },
                            wheel(e) {
                                if (Math.abs(e.deltaX) <= Math.abs(e.deltaY)) return;
                                e.preventDefault();
                                this.pos = this.wrap(this.pos - e.deltaX);
                                this.hold = true; clearTimeout(this.timer);
                                this.timer = setTimeout(() => this.hold = false, 2000);
                            }
                         }"
                         @pointerdown="down($event)"
                         @wheel="wheel($event)"
                         @click.capture="if (moved) { $event.preventDefault(); $event.stopPropagation(); moved = false }"
                         @dragstart.prevent
                         @mouseenter="paused = true"
                         @mouseleave="paused = false">
                        <div class="flex items-center gap-8 whitespace-nowrap" x-ref="track">
                            @foreach($partners as $partner)
                                <a href="{{ $partner->url }}" target="_blank" rel="noopener noreferrer"
                                   class="flex-shrink-0 opacity-80 hover:opacity-100 transition-opacity" title="{{ $partner->name }}">
                                    @if($partner->image)
                                        <img loading="lazy" src="{{ Str::startsWith($partner->image, 'http') ? $partner->image : Storage::disk('s3')->url($partner->image) }}"
                                             alt="{{ $partner->name }}" draggable="false" class="h-10 max-w-[160px] object-contain pointer-events-none">
                                    @else
                                        <span class="text-gray-400 text-sm bg-gray-700 px-3 py-1.5 rounded hover:bg-gray-600">{{ $partner->name }}</span>
                                    @endif
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
