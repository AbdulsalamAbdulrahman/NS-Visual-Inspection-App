<script lang="ts">
    import { Combobox } from 'bits-ui';
    import { fieldBox, bareInput, type InputSize } from './inputClasses';
    import Check from '~icons/ms/check';
    import ExpandMore from '~icons/ms/expand-more';
    import { cn } from '@/lib/utils';

    type Option = { value: string; label: string };

    type Props = {
        id: string;
        value: string | null;
        options: Option[];
        placeholder: string;
        /** Shown when typing matches nothing. */
        empty?: string;
        size?: InputSize;
        invalid?: boolean;
        class?: string;
    };

    let {
        id,
        value = $bindable(),
        options,
        placeholder,
        empty = 'No match',
        size = 'lg',
        invalid = false,
        class: className,
    }: Props = $props();

    let search = $state('');

    const selectedLabel = $derived(options.find((o) => o.value === value)?.label ?? '');

    // Every word typed must appear somewhere in the name ("first bank", "uba", "access").
    const filtered = $derived.by(() => {
        const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);

        return words.length === 0 ? options : options.filter((o) => words.every((w) => o.label.toLowerCase().includes(w)));
    });
</script>

<Combobox.Root
    type="single"
    items={filtered}
    inputValue={selectedLabel}
    value={value ?? ''}
    onValueChange={(next) => (value = next === '' ? null : next)}
    onOpenChange={(open) => {
        if (!open) {
            search = '';
        }
    }}
>
    <div class={fieldBox(size, invalid, cn('relative', className))}>
        <Combobox.Input
            {id}
            {placeholder}
            aria-invalid={invalid || undefined}
            autocomplete="off"
            class={cn(bareInput, 'pr-11 placeholder:text-mut')}
            oninput={(event) => (search = event.currentTarget.value)}
        />
        <Combobox.Trigger aria-label="Show all" class="absolute right-1 grid size-11 place-items-center rounded-lg text-mut">
            <ExpandMore class="size-6" aria-hidden="true" />
        </Combobox.Trigger>
    </div>
    <Combobox.Portal>
        <Combobox.Content
            sideOffset={6}
            class="z-50 max-h-[min(360px,var(--bits-combobox-content-available-height))] w-(--bits-combobox-anchor-width) overflow-hidden rounded-2xl border border-line bg-sf text-ink shadow-[0_18px_50px_rgba(0,0,0,.25)] outline-none"
        >
            <Combobox.Viewport class="p-1.5">
                {#each filtered as option (option.value)}
                    <Combobox.Item
                        value={option.value}
                        label={option.label}
                        class="flex min-h-12 cursor-pointer items-center gap-3 rounded-[10px] px-3 text-[15px] outline-none data-highlighted:bg-sf2"
                    >
                        {#snippet children({ selected })}
                            <span class="flex-1">{option.label}</span>
                            {#if selected}
                                <Check class="size-5 flex-none text-pri" aria-label="Selected" />
                            {/if}
                        {/snippet}
                    </Combobox.Item>
                {:else}
                    <p class="px-3 py-3 text-[15px] text-mut">{empty}</p>
                {/each}
            </Combobox.Viewport>
        </Combobox.Content>
    </Combobox.Portal>
</Combobox.Root>
