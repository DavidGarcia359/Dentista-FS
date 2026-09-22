<div x-data="planForm()" class="grid gap-4 md:grid-cols-2">
    <!-- Nuevo presupuesto -->
    @can('manage.presupuestos')
    <div class="card p-4">
        <h3 class="mb-1 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Nuevo presupuesto</h3>
        <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">El precio base del catálogo aparece prellenado y se puede ajustar a la firma.</p>

        <form method="POST" action="{{ route('plans.store', $patient) }}" class="space-y-3">
            @csrf
            <div>
                <x-input-label value="Resumen del tratamiento (opcional)" />
                <input type="text" name="description" placeholder="Ej. Ortodoncia superior completa"
                       class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
            </div>

            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs uppercase text-gray-400">
                        <th class="py-1">Procedimiento</th>
                        <th class="py-1">Diente</th>
                        <th class="py-1">Cant.</th>
                        <th class="py-1">Precio</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody id="plan-items">
                    <tr>
                        <td>
                            <select name="items[0][procedure_id]" data-price-row class="w-full rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white">
                                <option value="">Otro concepto…</option>
                                @foreach ($procedures as $procedure)
                                    <option value="{{ $procedure->id }}" data-base-price="{{ number_format((float) $procedure->base_price, 2, '.', '') }}">
                                        {{ $procedure->name }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td><input type="text" name="items[0][tooth]" class="w-16 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white" placeholder="11"></td>
                        <td><input type="number" name="items[0][quantity]" value="1" min="1" data-qty class="w-16 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white"></td>
                        <td><input type="number" step="0.01" min="0" name="items[0][price]" data-price class="w-28 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white"></td>
                        <td><button type="button" @click="removeRow($event.currentTarget.closest('tr'))" class="rounded px-1 text-red-500 hover:bg-red-50">&times;</button></td>
                    </tr>
                </tbody>
            </table>

            <div class="flex items-center justify-between gap-2">
                <button type="button" @click="addRow()" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-navy transition hover:border-gold dark:border-white/15 dark:text-white">
                    + Agregar partida
                </button>
                <p class="text-sm dark:text-gray-200">
                    Total: <span class="font-bold text-navy dark:text-white" x-text="totalText">$0.00</span>
                </p>
            </div>

            <div>
                <x-input-label value="Notas para el dentista (opcional)" />
                <textarea name="notes" rows="2" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2.5 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white"></textarea>
            </div>

            <button type="submit" class="rounded-lg bg-gold px-6 py-3 text-sm font-semibold text-navy transition hover:bg-gold-dark">
                Guardar presupuesto (borrador)
            </button>
        </form>
    </div>
    @endcan

    <!-- Lista de presupuestos -->
    <div class="card p-4">
        <h3 class="mb-3 text-sm font-semibold uppercase tracking-wide text-navy dark:text-white">Presupuestos ({{ $treatmentPlans->count() }})</h3>

        <div class="space-y-3">
            @forelse ($treatmentPlans as $plan)
                <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-sm font-semibold text-navy dark:text-white">{{ $plan->description ?: 'Presupuesto #'.$plan->id }}</p>
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold
                            {{ match ($plan->status->value) { 'accepted' => 'bg-green-100 text-green-800', 'completed' => 'bg-navy text-white', 'rejected' => 'bg-red-100 text-red-700', 'cancelled' => 'bg-gray-200 text-gray-600', default => 'bg-amber-100 text-amber-800' } }}">
                            {{ $plan->status->label() }}
                        </span>
                    </div>

                    <ul class="mt-2 space-y-1 text-xs text-gray-600 dark:text-gray-300">
                        @foreach ($plan->items as $item)
                            <li class="flex justify-between gap-2">
                                <span>{{ $item->tooth ? 'Diente '.$item->tooth.' · ' : '' }}{{ $item->description ?: 'Procedimiento' }}</span>
                                <span>x{{ $item->quantity }} · ${{ number_format($item->lineTotal(), 2) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <div class="mt-2 flex items-center justify-between text-sm">
                        <span class="text-gray-500 dark:text-gray-400">Total:</span>
                        <span class="font-bold text-navy dark:text-white">${{ number_format((float) $plan->total, 2) }}</span>
                    </div>
                    @if ($plan->status->value === 'accepted')
                        <div class="flex items-center justify-between text-sm">
                            <span class="text-gray-500 dark:text-gray-400">Pagado / Saldo:</span>
                            <span class="font-medium text-navy dark:text-white">${{ number_format($plan->paidAmount(), 2) }} / ${{ number_format($plan->balance(), 2) }}</span>
                        </div>
                    @endif

                    @can('manage.presupuestos')
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        @if ($plan->status->value === 'draft')
                            <form method="POST" action="{{ route('plans.status', $plan) }}">
                                @csrf
                                <button name="status" value="accepted" type="submit" class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-green-700">
                                    Marcar aceptado
                                </button>
                            </form>
                            <form method="POST" action="{{ route('plans.status', $plan) }}">
                                @csrf
                                <button name="status" value="rejected" type="submit" class="rounded-lg border border-gray-300 px-3 py-1.5 text-xs text-gray-700 transition hover:border-gold dark:border-white/15 dark:text-gray-200">
                                    Rechazado
                                </button>
                            </form>
                        @elseif ($plan->status->value === 'accepted')
                            <form method="POST" action="{{ route('plans.status', $plan) }}">
                                @csrf
                                <button name="status" value="completed" type="submit" class="rounded-lg bg-navy px-3 py-1.5 text-xs font-semibold text-white transition hover:opacity-90">
                                    Completado
                                </button>
                            </form>
                        @endif
                        <form method="POST" action="{{ route('plans.destroy', $plan) }}" onsubmit="return confirm('¿Eliminar este presupuesto?')">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="rounded-lg px-3 py-1.5 text-xs text-red-600 transition hover:bg-red-50">Eliminar</button>
                        </form>
                    </div>
                    @endcan
                </div>
            @empty
                <p class="text-sm text-gray-400">Sin presupuestos todavía.</p>
            @endforelse
        </div>
    </div>
</div>

<script>
    function planForm() {
        return {
            rows: 1,
            addRow() {
                const tbody = document.getElementById('plan-items');
                const i = this.rows++;
                const tr = document.createElement('tr');

                const td1 = document.createElement('td');
                const select = document.createElement('select');
                select.name = 'items[' + i + '][procedure_id]';
                select.dataset.priceRow = '';
                select.className = 'w-full rounded-lg border border-gray-300 px-2 py-2 text-sm focus:border-gold focus:ring-gold dark:border-white/15 dark:bg-night-card dark:text-white';
                let options = '<option value="">Otro concepto…</option>';
                @foreach ($procedures as $procedure)
                options += '<option value="{{ $procedure->id }}" data-base-price="{{ number_format((float) $procedure->base_price, 2, '.', '') }}">{{ addslashes($procedure->name) }}</option>';
                @endforeach
                select.innerHTML = options;
                select.addEventListener('change', () => autoPrice(select));
                td1.appendChild(select);

                const td2 = document.createElement('td');
                const tooth = document.createElement('input');
                tooth.type = 'text'; tooth.name = 'items[' + i + '][tooth]'; tooth.className = 'w-16 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white'; tooth.placeholder = '11';
                td2.appendChild(tooth);

                const td3 = document.createElement('td');
                const qty = document.createElement('input');
                qty.type = 'number'; qty.name = 'items[' + i + '][quantity]'; qty.value = 1; qty.min = 1; qty.className = 'w-16 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white'; qty.dataset.qty = '';
                qty.addEventListener('input', () => recalc());
                td3.appendChild(qty);

                const td4 = document.createElement('td');
                const price = document.createElement('input');
                price.type = 'number'; price.step = '0.01'; price.min = 0; price.name = 'items[' + i + '][price]'; price.className = 'w-28 rounded-lg border border-gray-300 px-2 py-2 text-sm dark:border-white/15 dark:bg-night-card dark:text-white'; price.dataset.price = '';
                price.addEventListener('input', () => recalc());
                td4.appendChild(price);

                const td5 = document.createElement('td');
                const del = document.createElement('button');
                del.type = 'button'; del.innerHTML = '&times;'; del.className = 'rounded px-1 text-red-500 hover:bg-red-50';
                del.onclick = () => td5.closest('tr').remove() || recalc();
                td5.appendChild(del);

                tr.append(td1, td2, td3, td4, td5);
                tbody.appendChild(tr);
                recalc();
            },
            removeRow(tr) {
                tr.remove();
                recalc();
            },
            get totalText() {
                return recalc();
            }
        };
    }

    function autoPrice(select) {
        const base = select.options[select.selectedIndex]?.dataset.basePrice;
        const price = select.closest('tr').querySelector('[data-price]');
        if (base && price) price.value = base;
        recalc();
    }

    function recalc() {
        let total = 0;
        document.querySelectorAll('#plan-items tr').forEach(tr => {
            const qty = parseFloat(tr.querySelector('[data-qty]')?.value || 1);
            const price = parseFloat(tr.querySelector('[data-price]')?.value || 0);
            total += qty * price;
        });
        const el = document.querySelector('[x-data="planForm()"] [x-text="totalText"]');
        if (el) el.textContent = '$' + total.toFixed(2);
        return '$' + total.toFixed(2);
    }

    document.addEventListener('DOMContentLoaded', function () {
        const firstSelect = document.querySelector('[data-price-row]');
        if (firstSelect) firstSelect.addEventListener('change', () => autoPrice(firstSelect));
        recalc();
    });
</script>