<div x-data="farmCalendar(@js(['url' => route('calendar.events', $currentFarm)]))"
     x-on:open-dialog.window="if ($event.detail === 'calendar') open()">

    <div class="cal-top">
        <div class="cal-nav">
            <button type="button" class="ac-icon-btn" @click="go(-1)" aria-label="Mois précédent"><iconify-icon icon="lucide:chevron-left"></iconify-icon></button>
            <button type="button" class="ac-icon-btn" @click="go(1)" aria-label="Mois suivant"><iconify-icon icon="lucide:chevron-right"></iconify-icon></button>
        </div>
        <h4 class="cal-title" x-text="monthLabel"></h4>
        <button type="button" class="ac-btn ac-btn--ghost ac-btn--sm" @click="goToday()">Aujourd'hui</button>
        <span class="cal-state" x-show="loading" x-cloak>Chargement...</span>
        <span class="cal-state" x-show="error" x-cloak>Le calendrier n'a pas pu être chargé.</span>
    </div>

    <div class="cal-layout">
        {{-- Grille du mois --}}
        <div>
            <div class="cal-dow">
                <span>Lun</span><span>Mar</span><span>Mer</span><span>Jeu</span><span>Ven</span><span>Sam</span><span>Dim</span>
            </div>
            <div class="cal-grid">ç
                <template x-for="d in days" :key="d.date">
                    <button type="button" class="cal-cell"
                            :class="{ 'is-out': !d.inMonth, 'is-today': d.isToday, 'is-sel': d.date === selected }"
                            @click="pick(d.date)">
                        <span class="cal-num" x-text="d.day"></span>
                        <template x-for="c in chips(d.date).slice(0, 2)" :key="c.key">
                            <span class="cal-chip" :class="'t-' + c.tone" :title="c.text">
                                <iconify-icon :icon="c.icon"></iconify-icon><span x-text="c.text"></span>
                            </span>
                        </template>
                        <span class="cal-more" x-show="chips(d.date).length > 2" x-text="'+' + (chips(d.date).length - 2)"></span>
                        <i class="cal-run" x-show="activeOn(d.date).length > 0"
                           :style="'opacity:' + Math.min(0.25 + activeOn(d.date).length * 0.12, 0.7)"></i>
                    </button>
                </template>
            </div>
        </div>

        {{-- Agenda du jour sélectionné --}}
        <aside class="cal-side">
            <h5 class="cal-side-title" x-text="selectedLabel"></h5>

            <template x-for="item in agenda()" :key="item.key">
                <a :href="item.url" class="cal-item">
                    <span class="ac-chip-icon" :class="'t-' + item.tone"><iconify-icon :icon="item.icon"></iconify-icon></span>
                    <div>
                        <strong x-text="item.title"></strong>
                        <small x-text="item.note"></small>
                        <small x-text="item.badge"></small>
                    </div>
                </a>
            </template>

            <div class="ac-empty" x-show="agenda().length === 0" x-cloak>
                <iconify-icon icon="lucide:calendar-days"></iconify-icon>Rien de prévu ce jour-là.
            </div>

            <div class="cal-legend">
                <div><iconify-icon icon="lucide:play"></iconify-icon>Début d'une campagne</div>
                <div><iconify-icon icon="lucide:flag"></iconify-icon>Fin prévue d'une campagne</div>
                <div><iconify-icon icon="lucide:recycle"></iconify-icon>Maturation prévue d'un lot</div>
                <div><i style="display:inline-block;width:18px;height:3px;background:var(--brand)"></i>Campagne en cours</div>
            </div>
        </aside>
    </div>
</div>