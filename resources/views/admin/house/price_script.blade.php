<script>
(() => {
    const mode = document.querySelector('select[name="discount_mode"]')
    if (!mode || mode.dataset.priceBound) return
    mode.dataset.priceBound = '1'
    const field = key => document.querySelector('input[name="house[' + key + ']"]')
    const base = field('base_price')
    const sale = field('sale_price')
    const percent = field('discount_percent')
    const area = field('square')
    const unit = field('price_square')
    const number = input => Number(input.value.replace(/\s/g, '').replace(',', '.'))

    function update() {
        const price = number(base)
        const discount = number(percent)
        percent.readOnly = mode.value !== 'percent'
        sale.readOnly = mode.value !== 'price'
        if (mode.value === 'none') sale.value = ''
        if (mode.value === 'percent') {
            const kopecks = Math.round(price * 100)
            const rate = Math.round(discount * 100)
            sale.value = price > 0 && rate > 0 && rate < 10000
                ? Math.round(kopecks * (10000 - rate) / 1000000) : ''
        }
        const total = mode.value === 'none' ? price : number(sale)
        const square = number(area)
        unit.value = total > 0 && square > 0 && (mode.value === 'none' || total < price)
            ? Math.round(Math.round(total * 100) / Math.round(square * 100)) : ''
    }

    mode.addEventListener('change', () => {
        if (mode.value !== 'percent') percent.value = ''
        update()
    })
    for (const input of [base, sale, percent, area]) input.addEventListener('input', update)
    update()
})()
</script>
