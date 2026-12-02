<style>
    .att-metric { background: #fff; border: 1px solid #e7e7ef; border-radius: .5rem; padding: .7rem .9rem; height: 100%; }
    .att-metric .k { font-size: .75rem; text-transform: uppercase; letter-spacing: .03em; color: #8592a3; }
    .att-metric .v { font-size: 1.4rem; font-weight: 600; color: #384551; }
    .att-metric.bad .v { color: #e5383b; }
    .att-metric.warn .v { color: #c77c02; }
    .att-overview td, .att-overview th { vertical-align: middle; white-space: nowrap; }

    /* Overview: marking for the day and the week (App\Support\Attendance\MarkingWeek). */
    .att-overview tbody tr.mk-row > td:first-child { border-left: 4px solid transparent; }
    .att-overview tbody tr.mk-none > td:first-child { border-left-color: #ef7b7b; }
    .att-overview tbody tr.mk-part > td:first-child { border-left-color: #f2b84b; }
    .att-overview tbody tr.mk-review > td:first-child { border-left-color: #7cc6e6; }
    .att-overview tbody tr.mk-none { background: #fffafa; }
    .mk-n { font-size: .8rem; color: #8592a3; }
    .mk-n b { font-weight: 700; }
    .mk-n-none { color: #c62828; } .mk-n-part { color: #a86a00; } .mk-n-done { color: #1b7a3a; }
    .mk-sep { color: #c4cad2; margin: 0 .35rem; }
    .mk-week { display: inline-flex; gap: 3px; }
    .mk-sq { display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; border-radius: 4px; background: #f1f2f4; flex: none; }
    .mk-sq small { font-size: .6rem; line-height: 1; color: rgba(0,0,0,.45); font-weight: 600; }
    .mk-sq.mk-done { background: #7fcf98; } .mk-sq.mk-review { background: #7cc6e6; }
    .mk-sq.mk-part { background: #f2b84b; } .mk-sq.mk-none { background: #ef7b7b; }
    .mk-sq.mk-empty { background: #e4e6ea; }
    .mk-sq.mk-future { background: transparent; border: 1px dashed #c4cad2; }
    .mk-sq.mk-future small { color: #b8bec6; }
    .mk-sq.mk-sel { outline: 2px solid #696cff; outline-offset: 1px; }
    .mk-legend span { display: inline-flex; align-items: center; gap: .35rem; }
    .mk-legend .mk-sq { width: 12px; height: 12px; border-radius: 3px; }
    .mk-chips { display: flex; flex-wrap: wrap; align-items: center; gap: .4rem; }
    .mk-chips-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: #8592a3; min-width: 5.5rem; }
    .mk-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin-right: .35rem; }
    .mk-chip-unmarked .mk-dot { background: #ef7b7b; } .mk-chip-partial .mk-dot { background: #f2b84b; } .mk-chip-marked .mk-dot { background: #7fcf98; }
    #att-table_wrapper .dt-length, #att-table_wrapper .dt-info, #att-table_wrapper .dt-paging { padding: .5rem 1rem; font-size: .85rem; }

    .att-grid { border-collapse: separate; border-spacing: 0; font-size: .78rem; }
    .att-grid th, .att-grid td { border-right: 1px solid #eceef1; border-bottom: 1px solid #eceef1; padding: .25rem .35rem; white-space: nowrap; background: #fff; }
    .att-grid thead th { position: sticky; top: 0; z-index: 2; background: #f5f5f9; text-align: center; font-weight: 600; }
    .att-grid .sticky-col { position: sticky; left: 0; z-index: 1; min-width: 210px; max-width: 260px; overflow: hidden; text-overflow: ellipsis; }
    .att-grid thead .sticky-col { z-index: 3; }
    .att-grid td.cell { width: 2.1rem; min-width: 2.1rem; text-align: center; cursor: pointer; font-weight: 600; user-select: none; }
    .att-grid td.cell:hover { outline: 2px solid #696cff; outline-offset: -2px; }
    .att-grid td.cell.future { background: #fafafa; color: #b8bec6; }
    .att-grid th.we, .att-grid td.we { background-image: linear-gradient(rgba(105,108,255,.05), rgba(105,108,255,.05)); }
    .att-grid th.today { background: #e7e7ff; }
    .att-present { color: #1b7a3a; background-color: #e9f7ee !important; }
    .att-absent { color: #c62828; background-color: #fdecec !important; }
    .att-leave { color: #5f5fb3; background-color: #efeffd !important; }
    .att-terminated { color: #fff; background-color: #6b7280 !important; }
    .att-moved { color: #0e7490; background-color: #e0f2fe !important; font-style: italic; }
    .att-pending { color: #8a5a00; background-color: #fff4d6 !important; }
    .att-grid tfoot td { background: #f8f9fa; font-weight: 600; text-align: center; }
    .att-grid tfoot td.short { color: #c62828; }
    .att-grid tfoot td.slot-staffed { background: #e9f7ee; color: #1b7a3a; }
    .att-grid tfoot td.slot-relief { background: #e0f2fe; color: #0e7490; }
    .att-grid tfoot td.slot-double { background: #fff4d6; color: #8a5a00; }
    .att-grid tfoot td.slot-vacant { background: #fdecec; color: #c62828; }
    .att-grid tr.former td { opacity: .6; }
    .att-grid .tot { text-align: right; min-width: 2.6rem; }
    .att-legend span { display: inline-block; border-radius: .25rem; padding: 0 .4rem; margin-right: .35rem; font-weight: 600; font-size: .78rem; }

    #att-pop { position: absolute; z-index: 1080; display: none; background: #fff; border: 1px solid #d9dee3; border-radius: .5rem; box-shadow: 0 .4rem 1.2rem rgba(0,0,0,.15); padding: .6rem; width: 240px; }
    #att-pop .btn { padding: .2rem .45rem; font-size: .78rem; }
    .att-side .card-body { font-size: .85rem; }
</style>
