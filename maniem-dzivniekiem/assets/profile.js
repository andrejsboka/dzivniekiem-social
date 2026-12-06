(() => {
    'use strict';

    const species = document.querySelector('[data-md-species]');
    if (species) {
        const breed = document.querySelector('[data-md-breed]');
        const other = document.querySelector('[data-md-other]');
        const searchLabel = document.querySelector('[data-md-breed-label]');
        const search = document.querySelector('[data-md-breed-search]');
        const groups = Array.from(breed.querySelectorAll('optgroup'));
        const normalize = (value) => value.toLocaleLowerCase('lv').normalize('NFD').replace(/[\u0300-\u036f]/g, '');

        const update = () => {
            const query = normalize(search.value.trim());
            other.hidden = species.value !== 'other';
            let activeGroup = false;
            for (const group of groups) {
                const active = group.dataset.mdBreeds === species.value;
                group.hidden = !active;
                group.disabled = !active;
                if (active) {
                    activeGroup = true;
                    for (const option of group.children) {
                        option.hidden = !option.selected && !normalize(option.textContent).includes(query);
                    }
                }
            }
            searchLabel.hidden = !activeGroup;
            breed.disabled = species.value === '';
        };

        species.addEventListener('change', () => {
            if (breed.selectedOptions[0]?.parentElement?.tagName === 'OPTGROUP') {
                breed.value = '';
            }
            search.value = '';
            update();
        });
        search.addEventListener('input', update);
        breed.addEventListener('change', update);
        species.form.addEventListener('md-draft-restore', () => {
            search.value = '';
            update();
        });
        update();
    }
})();
