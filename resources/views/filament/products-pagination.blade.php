<script>
    (() => {
        const installTableLoading = () => {
            if (!window.Livewire || window.__adminTableLoadingInstalled) {
                return
            }

            window.__adminTableLoadingInstalled = true
            let activeRequests = 0

            const getTable = (component) => component?.el?.querySelector?.('.fi-ta')
                ?? component?.el?.closest?.('.fi-ta')

            const showLoading = (table) => {
                if (!table) {
                    return
                }

                table.classList.add('admin-table-is-loading')

                if (table.querySelector('.admin-table-loading')) {
                    return
                }

                const loading = document.createElement('div')
                loading.className = 'admin-table-loading'
                loading.setAttribute('role', 'status')
                loading.innerHTML = '<span class="admin-table-loading-spinner"></span><span>Loading...</span>'
                table.append(loading)
            }

            const hideLoading = () => {
                activeRequests = Math.max(0, activeRequests - 1)

                if (activeRequests > 0) {
                    return
                }

                document.querySelectorAll('.admin-table-is-loading').forEach((table) => {
                    table.classList.remove('admin-table-is-loading')
                    table.querySelector('.admin-table-loading')?.remove()
                })
            }

            window.Livewire.hook('commit', ({ component, succeed, fail }) => {
                const table = getTable(component)

                if (!table) {
                    return
                }

                activeRequests++
                showLoading(table)
                succeed(hideLoading)
                fail(hideLoading)
            })
        }

        installTableLoading()

        document.addEventListener('livewire:init', installTableLoading, { once: true })
    })()
</script>

<style>
    .fi-ta {
        position: relative;
    }

    .admin-table-loading {
        position: absolute;
        inset: 0;
        z-index: 20;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 0.6rem;
        background: color-mix(in srgb, white 65%, transparent);
        color: rgb(75 85 99);
        font-size: 0.875rem;
        font-weight: 600;
        pointer-events: all;
    }

    .admin-table-loading-spinner {
        width: 1.1rem;
        height: 1.1rem;
        border: 2px solid rgb(209 213 219);
        border-top-color: rgb(185 28 28);
        border-radius: 9999px;
        animation: admin-table-spin 0.7s linear infinite;
    }

    @keyframes admin-table-spin {
        to { transform: rotate(360deg); }
    }

    .fi-pagination-go-to-ctn {
        grid-column-start: 3;
        justify-self: end;
    }

    .fi-pagination-go-to {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        white-space: nowrap;
        font-size: 0.875rem;
        font-weight: 600;
    }

    .fi-pagination-go-to-menu {
        position: relative;
    }

    .fi-pagination-go-to-trigger {
        display: inline-flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        min-width: 5rem;
        padding: 0.375rem 0.625rem 0.375rem 0.75rem;
        border-radius: 0.5rem;
        background: white;
        box-shadow: 0 0 0 1px rgb(3 7 18 / 0.1), 0 1px 2px rgb(0 0 0 / 0.05);
        font-variant-numeric: tabular-nums;
    }

    .fi-pagination-go-to-trigger svg {
        width: 1.1rem;
        height: 1.1rem;
        color: rgb(156 163 175);
    }

    /* Opens upward: the pagination bar sits at the bottom of the table. */
    .fi-pagination-go-to-list {
        position: absolute;
        right: 0;
        bottom: calc(100% + 0.375rem);
        z-index: 30;
        width: 100%;
        min-width: 5rem;
        max-height: 16rem;
        overflow-y: auto;
        padding: 0.25rem;
        border-radius: 0.5rem;
        background: white;
        box-shadow: 0 0 0 1px rgb(3 7 18 / 0.1), 0 10px 25px -5px rgb(0 0 0 / 0.15);
        font-variant-numeric: tabular-nums;
    }

    .fi-pagination-go-to-list li {
        cursor: pointer;
        padding: 0.375rem 0.75rem;
        border-radius: 0.375rem;
        font-weight: 500;
    }

    .fi-pagination-go-to-list li:hover {
        background: rgb(243 244 246);
    }

    .fi-pagination-go-to-list li[data-current] {
        background: rgb(185 28 28);
        color: white;
        font-weight: 700;
    }

    .dark .fi-pagination-go-to-trigger,
    .dark .fi-pagination-go-to-list {
        background: rgb(24 24 27);
        box-shadow: 0 0 0 1px rgb(255 255 255 / 0.1);
    }

    .dark .fi-pagination-go-to-list li:hover {
        background: rgb(39 39 42);
    }

    .fi-pagination-go-to-total {
        font-weight: 500;
        color: rgb(107 114 128);
    }
</style>
