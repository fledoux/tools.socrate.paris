@if (config('xerox.snmp_host') && config('xerox.snmp_community'))
    <div class="row g-4" id="xerox-levels" role="status"><div>Lecture des niveaux Xerox…</div></div>
    <template id="xerox-level">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="text-break me-auto"></span>
                <strong class="small text-end"></strong>
            </div>
            <div class="progress rounded-pill mt-2" style="height: .6rem" aria-hidden="true">
                <div class="progress-bar rounded-pill"></div>
            </div>
        </div>
    </template>
    <script>
        (() => {
            const panel = document.getElementById('xerox-levels');
            const template = document.getElementById('xerox-level');
            const status = document.getElementById('xerox-status');
            const badgeClass = tone => 'badge rounded-pill border border-' + tone + ' text-' + tone + '-emphasis';
            const setStatus = (tone, label) => {
                if (!status) return;
                status.className = badgeClass(tone);
                status.textContent = label;
            };
            const levelTone = ({ percent, wasteStatus }) => {
                if (wasteStatus === 'Plein' || percent === 0) return 'danger';
                if (wasteStatus === 'Presque plein' || (percent !== null && percent <= 10)) return 'warning';
                if (percent === null && wasteStatus !== 'Capacité disponible') return 'secondary';
                return 'success';
            };
            const inks = {
                cyan: ['Cyan', '#00a9dc'],
                magenta: ['Magenta', '#df147a'],
                yellow: ['Jaune', '#f4c714'],
                black: ['Noir', 'var(--bs-emphasis-color)'],
            };
            const cmykOrder = Object.keys(inks);
            const describe = ({ name, index, percent, wasteStatus }) => {
                if (wasteStatus) {
                    return { group: 'Autres consommables', label: 'Bac de toner usagé', index, percent, wasteStatus, color: 'var(--bs-secondary)' };
                }
                const title = name.split(';')[0].trim();
                const match = title.match(/^(black|cyan|magenta|yellow) (toner|drum) cartridge\s*(\d*)$/i);
                if (!match) {
                    const label = /^waste cartridge$/i.test(title) ? 'Bac de récupération' : title;
                    return { group: 'Autres consommables', label, index, percent, color: 'var(--bs-secondary)' };
                }
                const ink = match[1].toLowerCase();
                const [label, color] = inks[ink];
                const group = match[2].toLowerCase() === 'toner' ? 'Toners' : 'Tambours';
                return { group, label: (label + ' ' + match[3]).trim(), index, percent, color, ink, slot: Number(match[3]) };
            };
            const render = levels => {
                panel.replaceChildren();
                const supplies = levels.map(describe);
                const tones = new Set();
                for (const group of ['Toners', 'Tambours', 'Autres consommables']) {
                    const items = supplies.filter(item => item.group === group);
                    if (!items.length) continue;
                    if (group !== 'Autres consommables') {
                        items.sort((a, b) => cmykOrder.indexOf(a.ink) - cmykOrder.indexOf(b.ink) || a.slot - b.slot);
                    }

                    const section = document.createElement('section');
                    section.className = group === 'Autres consommables' ? 'col-12' : 'col-12 col-md-6';
                    const heading = document.createElement('h3');
                    heading.className = 'h6 text-body-secondary mb-3';
                    heading.textContent = group;
                    section.append(heading);

                    for (const item of items) {
                        const { label, index, percent, color, wasteStatus } = item;
                        const tone = levelTone(item);
                        tones.add(tone);
                        const row = template.content.firstElementChild.cloneNode(true);
                        if (section.childElementCount > 1) row.className = 'mt-3';
                        const name = row.querySelector('span.text-break');
                        const value = row.querySelector('strong');
                        const duplicate = items.some(item => item.label === label && item.index !== index);
                        name.textContent = duplicate ? label + ' (' + index + ')' : label;
                        if (wasteStatus) {
                            row.querySelector('.progress').remove();
                            value.textContent = wasteStatus === 'Capacité disponible' && percent !== null
                                ? percent + ' % de capacité libre' : wasteStatus;
                        } else if (percent === null) {
                            value.textContent = 'Niveau inconnu';
                            value.classList.add('text-body-secondary');
                            row.querySelector('.progress').remove();
                        } else {
                            const bar = row.querySelector('.progress-bar');
                            bar.style.backgroundColor = color;
                            bar.style.width = percent + '%';
                            value.textContent = percent + ' %';
                            if (tone === 'danger') value.textContent = 'Vide · ' + value.textContent;
                            if (tone === 'warning') value.textContent = 'Faible · ' + value.textContent;
                        }
                        if (tone === 'warning' || tone === 'danger') value.className = badgeClass(tone);
                        section.append(row);
                    }
                    panel.append(section);
                }
                const labels = { danger: 'Critique', warning: 'Vigilance', secondary: 'Incomplet', success: 'Normal' };
                const priority = Object.keys(labels).find(tone => tones.has(tone));
                setStatus(priority, labels[priority]);
            };

            const showError = message => {
                setStatus('secondary', 'Indisponible');
                const notice = document.createElement('div');
                notice.className = 'd-flex flex-wrap align-items-center gap-2';
                const retry = document.createElement('button');
                retry.type = 'button';
                retry.className = 'btn btn-sm btn-outline-primary';
                retry.textContent = 'Réessayer';
                retry.addEventListener('click', load);
                notice.append(message, retry);
                panel.replaceChildren(notice);
            };

            async function load() {
                setStatus('secondary', 'Lecture…');
                const loading = document.createElement('div');
                loading.textContent = 'Lecture des niveaux Xerox…';
                panel.replaceChildren(loading);
                const controller = new AbortController();
                const timeout = setTimeout(() => controller.abort(), 10000);
                let levels;
                try {
                    const response = await fetch(@json(route('xerox-order.levels')), {
                        cache: 'no-store',
                        headers: { Accept: 'application/json' },
                        signal: controller.signal,
                    });
                    if (response.status === 401) return showError('Session expirée. Reconnectez-vous.');
                    if (!response.ok) return showError('Erreur du serveur (' + response.status + ').');
                    levels = await response.json();
                } catch (error) {
                    return showError(controller.signal.aborted
                        ? 'La lecture des niveaux a pris trop de temps.'
                        : 'Impossible de récupérer les niveaux auprès du serveur.');
                } finally {
                    clearTimeout(timeout);
                }

                if (!Array.isArray(levels)) return showError('Réponse du serveur inattendue.');
                if (!levels.length) return showError('Aucun niveau reçu de l’imprimante.');
                try {
                    render(levels);
                } catch (error) {
                    console.error('Affichage des niveaux Xerox', error);
                    showError('Impossible d’afficher les niveaux reçus.');
                }
            }

            load();
        })();
    </script>
@endif
