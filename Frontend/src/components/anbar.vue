<template>
  <div class="inventory-page" :class="{ 'movement-page-active': inventoryView === 'movements' || inventoryView === 'service-tags' }">
    <section v-if="false" class="inventory-view-switch">
      <div class="inventory-view-title">
        <span>مدیریت خدمات</span>
        <h2>نمایش خدمات را انتخاب کنید</h2>
        <p>برای کارهای روزمره از جدول خدمات استفاده کنید و برای بررسی سریع، نمای چارت را ببینید.</p>
      </div>

      <div class="inventory-tabs" role="tablist" aria-label="نوع نمایش خدمات">
        <button
          type="button"
          role="tab"
          :aria-selected="inventoryView === 'table'"
          :class="{ active: inventoryView === 'table' }"
          @click="inventoryView = 'table'"
        >
          <span>جدولی</span>
          <strong>نمایش جدولی</strong>
          <small>ثبت، ویرایش، جست‌وجو و پورسانت</small>
        </button>

        <button
          type="button"
          role="tab"
          :aria-selected="inventoryView === 'chart'"
          :class="{ active: inventoryView === 'chart' }"
          @click="inventoryView = 'chart'"
        >
          <span>چارت</span>
          <strong>نمایش به صورت چارت</strong>
          <small>بررسی سریع خدمات بخش انتخاب‌شده</small>
        </button>
      </div>
    </section>

    <aside v-if="inventoryView !== 'movements' && inventoryView !== 'service-tags'" class="section-panel">
      <div class="inventory-structure-head">
        <button v-if="can('inventory.sections.create')" class="structure-add-root-btn" type="button" title="ایجاد بخش" aria-label="ایجاد بخش" @click="addRootSection">
          <span aria-hidden="true">+</span>
        </button>
        <div class="structure-title-wrap">
          <button
            type="button"
            class="structure-expand-all-btn"
            :class="{ expanded: allTreeExpanded }"
            :disabled="!expandableSectionKeys.length"
            :title="allTreeExpanded ? 'بستن همهٔ بخش‌ها' : 'باز کردن همهٔ بخش‌ها'"
            :aria-label="allTreeExpanded ? 'بستن همهٔ بخش‌ها' : 'باز کردن همهٔ بخش‌ها'"
            :aria-expanded="String(allTreeExpanded)"
            @click="toggleAllTreeNodes"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>
          </button>
        </div>
      </div>

      <!-- درخت ارتفاع محدود و اسکرول دارد؛ بدون بزرگ‌نمایی/بازشدن روی هاور. -->
      <div class="inventory-tree-frame">
      <div ref="inventoryTree" class="inventory-tree">
        <div
          v-for="node in inventoryTreeNodes"
          :key="sectionKey(node.section)"
          class="tree-node"
            :class="{ active: activeTreeKey === sectionKey(node.section), root: node.level === 1, leaf: !node.hasChildren }"
          :style="{ '--tree-depth': node.level - 1, '--node-accent': sectionColor(node.section) }"
          @click="selectTreeNode(node.section)"
        >
          <button
            type="button"
            class="tree-toggle-btn"
            :class="{ open: isTreeExpanded(node.section) }"
            :disabled="!node.hasChildren"
            title="باز و بسته کردن"
            aria-label="باز و بسته کردن"
            @click.stop="toggleTreeNode(node.section)"
          ></button>
          <input v-model="node.section.name" :readonly="!can('inventory.update') && Boolean(node.section.id)" :title="node.section.name || treePlaceholder(node.level)" :placeholder="treePlaceholder(node.level)" @click.stop @focus="selectTreeNode(node.section)">
          <button
            type="button"
            class="tree-photo-btn"
            :class="{ off: !sectionPhotosRequired(node.section) }"
            :title="sectionPhotosRequired(node.section) ? 'ثبت عکس قبل و بعد برای این بخش الزامی است' : 'برای این خدمت ثبت عکس قبل و بعد الزامی نیست.'"
            :aria-label="sectionPhotosRequired(node.section) ? 'الزام عکس روشن' : 'الزام عکس خاموش'"
            :aria-pressed="sectionPhotosRequired(node.section)"
            @click.stop="toggleSectionPhotosRequired(node.section)"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M9 7h1.2l1-1.5h3.6L16 7H18a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2h3z"/>
              <circle cx="12" cy="13" r="3.2"/>
            </svg>
            <i v-if="!sectionPhotosRequired(node.section)" class="tree-photo-off-mark" aria-hidden="true">×</i>
          </button>
          <button v-if="can('inventory.section_commission.view')"
            type="button"
            class="tree-commission-btn"
            :class="{
              active: sectionHasCommissionRule(node.section),
              'has-personal': sectionHasPersonalCommissions(node.section),
            }"
            :title="sectionCommissionTooltip(node.section)"
            :aria-label="sectionCommissionModalTitle(node.section)"
            @click.stop="openSectionCommissionModal(node.section)"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M9.2 15.4 14.9 8.6M9.5 9.5h.01M14.5 14.5h.01"/></svg>
            <i v-if="sectionHasCommissionRule(node.section)" class="tree-commission-active-mark" aria-hidden="true">✓</i>
          </button>
          <button
            v-if="canBulkIncreasePrice && isSubsection(node.section) && (!node.hasChildren || sectionItemCount(node.section) > 0)"
            type="button"
            class="tree-bulk-price-btn"
            title="افزایش گروهی قیمت و هزینه"
            aria-label="افزایش گروهی قیمت و هزینه"
            @click.stop="openBulkPriceModal(node.section)"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 17l6-6 4 4 6-7"/><path d="M15 8h5v5"/></svg>
          </button>
          <div class="tree-color-picker"><button type="button" class="tree-color-btn" title="رنگ فعلی این آیتم؛ برای بازکردن پالت کلیک کنید" @click.stop="toggleSectionColorMenu(sectionKey(node.section), $event)"><span :style="{ background: sectionColor(node.section) }"></span></button><div v-if="colorPickerSectionKey === sectionKey(node.section)" class="section-color-menu tree-color-menu" :style="colorMenuStyle" @click.stop><button v-for="color in sectionColorsList" :key="color" type="button" class="section-color-swatch" :style="{ background: color }" :title="`انتخاب رنگ ${color}`" @click="setSectionColorFor(sectionKey(node.section), color)"></button><button type="button" class="section-color-reset" @click="setSectionColorFor(sectionKey(node.section), '')">حذف رنگ</button></div></div>
          <span class="tree-count">{{ treeNodeCount(node.section).toLocaleString('fa-IR') }}</span>
          <span
            v-if="treeLowStock(node.section).count"
            class="tree-low-count"
            :class="{ zero: treeLowStock(node.section).zero }"
            :title="`${treeLowStock(node.section).count.toLocaleString('fa-IR')} آیتم به حداقل موجودی رسیده${treeLowStock(node.section).zero ? '؛ بعضی تمام شده‌اند' : ''}`"
          >{{ treeLowStock(node.section).count.toLocaleString('fa-IR') }}</span>
          <span class="tree-spacer" aria-hidden="true"></span>
          <button
            type="button"
            class="tree-add-btn"
            title="افزودن زیرشاخه"
            aria-label="افزودن زیرشاخه"
            v-if="can('inventory.subsections.create')"
            @click.stop="addChildSection(sectionKey(node.section), node.level + 1)"
          >+</button>
          <button v-if="can('inventory.delete')" type="button" class="tree-more-btn" title="حذف" aria-label="حذف" @click.stop="removeSectionNode(node.section)">×</button>
        </div>

            <small v-if="!inventoryTreeNodes.length" class="tree-empty">اولین خدمت را بسازید</small>
      </div>
      </div>

      <button v-if="false" class="delete-section-btn" type="button" @click="removeActiveSection">
        <span aria-hidden="true">×</span>
        حذف گروه انتخاب‌شده
      </button>
    </aside>

    <main class="inventory-main" :class="{ 'chart-mode': inventoryView === 'chart', 'movement-mode': inventoryView === 'movements', 'service-tags-mode': inventoryView === 'service-tags' }">
      <section v-if="inventoryView !== 'movements' && inventoryView !== 'service-tags'" class="inventory-toolbar">
        <div class="inventory-search" :class="{ 'has-low-stock': lowStockRows.length || lowStockOnly }">
          <span class="search-icon" aria-hidden="true">⌕</span>
          <input
            v-model.trim="searchQuery"
            type="search"
            placeholder="جست‌وجو در کل خدمات؛ نام خدمت، بخش، مبلغ یا معرف..."
            aria-label="جست‌وجو در کل خدمات"
          >
          <span v-if="searchQuery" class="search-result-count">
            {{ displayedRows.length }} نتیجه
          </span>
          <button
            v-if="searchQuery"
            class="search-clear"
            type="button"
            aria-label="پاک کردن جست‌وجو"
            @click="searchQuery = ''"
          >×</button>
          <button
            v-if="lowStockRows.length || lowStockOnly"
            type="button"
            class="low-stock-toggle"
            :class="{ active: lowStockOnly }"
            :title="lowStockOnly ? 'بازگشت به نمایش عادی' : `نمایش همهٔ آیتم‌های کم‌موجودی (${lowStockRows.length.toLocaleString('fa-IR')})`"
            :aria-label="lowStockOnly ? 'بازگشت به نمایش عادی' : 'نمایش همهٔ آیتم‌های کم‌موجودی'"
            :aria-pressed="lowStockOnly"
            @click="lowStockOnly = !lowStockOnly"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4 3 19h18z"/><path d="M12 10v4M12 16.5h.01"/></svg>
          </button>
        </div>

        <div class="inventory-inline-tabs" role="tablist" aria-label="نوع نمایش خدمات">
          <button
            type="button"
            role="tab"
            title="نمایش جدولی"
            aria-label="نمایش جدولی"
            :aria-selected="inventoryView === 'table'"
            :class="{ active: inventoryView === 'table' }"
            @click="inventoryView = 'table'"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 5h16v14H4z"/><path d="M4 10h16M9 5v14M15 5v14"/></svg>
          </button>
          <button
            type="button"
            role="tab"
            title="نمایش چارت"
            aria-label="نمایش چارت"
            :aria-selected="inventoryView === 'chart'"
            :class="{ active: inventoryView === 'chart' }"
            @click="inventoryView = 'chart'"
          >
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 19V10h4v9M10 19V5h4v14M16 19v-7h4v7M3 19h18"/></svg>
          </button>
        </div>

        <div class="inventory-save-actions">
          <button class="service-tags-page-btn" type="button" @click="openServiceTagsPage">
            <span>🏷</span>
            نواحی
          </button>
          <button class="inventory-addons-page-btn" type="button" @click="openAddonManager">
            <span>✦</span>
            مدیریت جانبی‌ها
          </button>
          <button v-if="moduleOn('beauty')" class="face-problems-page-btn" type="button" title="تنظیم مشکلات چهره برای زیبایار" @click="openFaceProblemsSettings">
            <span>◎</span>
            مشکلات چهره
          </button>
          <span class="save-status" :class="saveState">
            {{ saveStatusText }}
          </span>
          <span v-if="hasUnsavedChanges" class="save-reminder">برای ثبت تغییرات روی «ذخیره تغییرات» بزنید</span>
          <button
            class="save-inventory-btn"
            type="button"
            :disabled="isSaving || isFetching || !hasUnsavedChanges"
            @click="saveData(true)"
          >
            {{ isSaving ? 'در حال ذخیره...' : hasUnsavedChanges ? 'ذخیره تغییرات' : 'تغییری برای ذخیره نیست' }}
          </button>
        </div>
      </section>

      <section v-if="inventoryView === 'table'" class="table-section">
        <div v-if="false" class="inventory-search">
          <span class="search-icon" aria-hidden="true">⌕</span>
          <input
            v-model.trim="searchQuery"
            type="search"
            placeholder="جست‌وجو در کل خدمات؛ نام خدمت، بخش، مبلغ یا معرف..."
            aria-label="جست‌وجو در کل خدمات"
          >
          <span v-if="searchQuery" class="search-result-count">
            {{ displayedRows.length }} نتیجه
          </span>
          <button
            v-if="searchQuery"
            class="search-clear"
            type="button"
            aria-label="پاک کردن جست‌وجو"
            @click="searchQuery = ''"
          >×</button>
        </div>

        <div v-if="can('inventory.create') || lowStockOnly || searchQuery" class="panel-head table-panel-head">
          <button
            v-if="!isRootSelection && !lowStockOnly && can('inventory.create')"
            class="structure-add-root-btn"
            type="button"
            :disabled="needsCompletedHierarchy"
            :title="needsCompletedHierarchy ? 'ابتدا یک زیرشاخه انتخاب کنید' : 'افزودن ردیف جدید'"
            aria-label="افزودن ردیف جدید"
            @click="addRow"
          ><span aria-hidden="true">+</span></button>
          <!-- توضیح فقط وقتی جدول چیزی غیر از بخش انتخاب‌شده را نشان می‌دهد. -->
          <div v-if="lowStockOnly || searchQuery">
            <h3>{{ lowStockOnly ? `آیتم‌های کم‌موجودی (${displayedRows.length.toLocaleString('fa-IR')})` : 'نتایج جست‌وجو در کل خدمات' }}</h3>
            <p>{{ lowStockOnly ? 'از همهٔ بخش‌ها؛ تمام‌شده‌ها اول. با کلیک روی نام بخش به همان زیرخدمت می‌روید.' : 'نتایج همه بخش‌ها نمایش داده می‌شوند.' }}</p>
          </div>
        </div>

        <div v-if="isRootSelection && !searchQuery" class="inventory-branch-message">
          <strong>تعریف خدمت در بخش اصلی مجاز نیست</strong>
          <span>برای تعریف خدمت باید یک زیر‌بخش از «{{ activeSectionName }}» را انتخاب کنید؛ اگر زیر‌بخشی وجود ندارد، با دکمه «+» آن را بسازید.</span>
        </div>

        <div v-else-if="needsCompletedHierarchy && !searchQuery" class="inventory-branch-message">
          <strong>تعریف خدمت در بخش اصلی مجاز نیست</strong>
          <span>برای تعریف خدمت باید ابتدا با دکمه «+» یک زیر‌بخش ایجاد کرده و همان زیر‌بخش را انتخاب کنید.</span>
        </div>

        <div v-else class="table-scroll-shell">
        <div
          ref="inventoryTableWrap"
          class="table-wrap"
          @scroll="syncFloatingHScrollFromTable"
        >
          <table aria-label="فهرست خدمات">
            <colgroup>
              <col class="name-col">
              <col class="tags-col">
              <col class="addons-col">
              <col class="money-col">
              <col class="money-col">
              <col class="stock-col">
              <col class="min-col">
              <col v-if="moduleOn('followups')" class="followup-col">
              <col v-if="careModule.enabled" class="care-col">
              <col class="commission-col">
              <col class="active-col">
              <col class="qty-col">
              <col class="booking-col">
              <col class="action-col">
            </colgroup>
            <thead>
              <tr>
                <th>نام کالا / خدمت</th>
                <th>نواحی</th>
                <th title="جانبی‌های پیش‌فرض">جانبی‌ها</th>
                <th v-if="fieldView('price')">قیمت کالا <small class="toman-unit">(تومان)</small></th>
                <th v-if="fieldView('cost')">هزینه مواد <small class="toman-unit">(تومان)</small></th>
                <th v-if="fieldView('stock')">موجودی</th>
                <th v-if="fieldView('min_stock')">حداقل</th>
                <th v-if="moduleOn('followups')">دوره پیگیری<br><small>(روز)</small></th>
                <th v-if="careModule.enabled" title="صفحهٔ مراقبتی که بعد از «انجام شد» برای مراجعه‌کننده پیامک می‌شود">مراقبت‌ها</th>
                <th v-if="fieldView('item_commission')">پورسانت کلی</th>
                <th>فعال</th>
                <th title="نمایش فیلد تعداد / سی‌سی در نوبت‌دهی">تعداد/سی‌سی</th>
                <th v-if="fieldView('booking')">وقت‌دهی</th>
                <th></th>
              </tr>
            </thead>

            <tbody>
              <tr
                v-for="(row, index) in displayedRows"
                :key="row.localId"
                :title="searchQuery || lowStockOnly ? `بخش: ${sectionNameForRow(row)}` : ''"
                :data-row-id="row.localId"
                :class="{ selected: selectedRow?.localId === row.localId, 'stock-low-row': row.trackStock && stockClass(row.stock, row.minStock) === 'stock-low', 'row-flash': flashRowId === row.localId }"
                @click="selectRow(row)"
              >
                <td v-lock-controls="!rowGeneralEditable(row)" data-label="نام کالا / خدمت" class="mobile-service-name">
                  <input v-model="row.name" type="text" placeholder="نام کالا">
                  <button v-if="lowStockOnly" type="button" class="row-section-name row-section-link" title="رفتن به همین زیرخدمت" @click.stop="goToLowStockRow(row)">{{ sectionNameForRow(row) }} ←</button>
                  <small v-else-if="searchQuery" class="row-section-name">{{ sectionNameForRow(row) }}</small>
                </td>
                <td v-lock-controls="!rowGeneralEditable(row)" data-label="نواحی" class="mobile-service-tags">
                  <!-- همیشه یک خط: همهٔ نواحی، حذف و افزودن داخل پنجرهٔ همین دکمه است. -->
                  <button
                    data-keep-enabled
                    type="button"
                    class="service-tags-compact"
                    :class="{ empty: !row.serviceTags?.length }"
                    :title="row.serviceTags?.length ? row.serviceTags.join('، ') : 'انتخاب ناحیه'"
                    aria-haspopup="dialog"
                    @click.stop="openServiceTagPicker(row, $event)"
                  >
                    <span>{{ row.serviceTags?.length ? row.serviceTags[0] : 'انتخاب ناحیه' }}</span>
                    <b v-if="row.serviceTags?.length > 1">+{{ (row.serviceTags.length - 1).toLocaleString('fa-IR') }}</b>
                  </button>
                </td>
                <td v-lock-controls="!rowGeneralEditable(row)" data-label="جانبی‌ها">
                  <button class="inventory-addons-btn" type="button" @click.stop="openDefaultAddonsModal(row)">
                    <b>{{ row.addonDefinitionIds.length.toLocaleString('fa-IR') }}</b><span>+</span>
                  </button>
                </td>
                <td v-if="fieldView('price')" v-lock-controls="!fieldEdit('price', row)" data-label="قیمت کالا">
                  <input
                    type="text"
                    :value="formatNumberWithCommas(row.amount)"
                    @input="e => onMoneyInput(e, row, 'amount')"
                  >
                </td>
                <td v-if="fieldView('cost')" v-lock-controls="!fieldEdit('cost', row)" data-label="هزینه مواد">
                  <input
                    type="text"
                    :value="formatNumberWithCommas(row.price)"
                    @input="e => onMoneyInput(e, row, 'price')"
                  >
                </td>
                <td v-if="fieldView('stock')" v-lock-controls="!fieldEdit('stock', row)" data-label="موجودی">
                  <div class="stock-cell">
                    <strong :class="row.trackStock ? stockClass(row.stock, row.minStock) : ''">{{ row.trackStock ? Number(row.stock || 0).toLocaleString('fa-IR') : 'بدون پیگیری' }}</strong>
                    <button type="button" title="افزایش یا کاهش موجودی" @click.stop="openStockMovement(row)">±</button>
                    <label><input v-model="row.trackStock" type="checkbox"> پیگیری</label>
                  </div>
                </td>
                <td v-if="fieldView('min_stock')" v-lock-controls="!fieldEdit('min_stock', row)" data-label="حداقل موجودی"><input v-model.number="row.minStock" type="number" min="0" step="1" @input="sanitizeStockInput($event, row, 'minStock')"></td>
                <td v-if="moduleOn('followups')" v-lock-controls="!rowGeneralEditable(row)" data-label="دوره پیگیری (روز)"><input v-model.number="row.followupDays" type="number" min="0" placeholder="۰"></td>
                <td v-if="careModule.enabled" v-lock-controls="!rowGeneralEditable(row)" data-label="مراقبت‌ها" class="care-cell">
                  <select v-model="row.carePageId" class="care-select" :class="{ empty: !row.carePageId }" :title="carePageTitle(row.carePageId) || 'صفحهٔ مراقبتی انتخاب نشده'">
                    <option value="">بدون مراقبت</option>
                    <option v-for="page in careModule.pages" :key="page.id" :value="String(page.id)">{{ page.title }}</option>
                    <option v-if="row.carePageId && !carePageTitle(row.carePageId)" :value="row.carePageId">صفحهٔ غیرفعال / حذف‌شده</option>
                  </select>
                </td>
                <td v-if="fieldView('item_commission')" v-lock-controls="!fieldEdit('item_commission', row)" data-label="پورسانت کلی">
                  <div class="commission-cell">
                    <button
                      class="commission-chip"
                      type="button"
                      title="تنظیم پورسانت پیش‌فرض معرف"
                      @click.stop="openCommissionModal(row, 'item')"
                    >
                      <small>تنظیم پیش‌فرض</small>
                      <strong>{{ commissionDefined(row) ? commissionLabel(row.defaultCommissionType, row.defaultCommissionValue) : 'بدون پورسانت' }}</strong>
                    </button>
                    <button
                      v-if="commissionDefined(row)"
                      class="commission-delete"
                      type="button"
                      title="حذف پورسانت این خدمت"
                      :aria-label="`حذف پورسانت ${row.name || 'این خدمت'}`"
                      :disabled="commissionDeleting"
                      @click.stop="deleteSavedCommission({ title: row.name || 'این خدمت', rows: [row] })"
                    >حذف</button>
                  </div>
                </td>
                <td v-lock-controls="!rowGeneralEditable(row)" data-label="فعال"><input class="check" type="checkbox" v-model="row.active"></td>
                <td v-lock-controls="!rowGeneralEditable(row)" data-label="تعداد/سی‌سی" class="qty-toggle-cell">
                  <button
                    type="button"
                    class="row-qty-btn"
                    :class="{ off: !rowShowQuantity(row) }"
                    :title="rowShowQuantity(row) ? 'نمایش تعداد / سی‌سی در نوبت‌دهی روشن است' : 'فیلد تعداد / سی‌سی در نوبت‌دهی برای این خدمت مخفی است'"
                    :aria-label="rowShowQuantity(row) ? 'نمایش تعداد / سی‌سی روشن' : 'نمایش تعداد / سی‌سی خاموش'"
                    :aria-pressed="rowShowQuantity(row)"
                    @click.stop="toggleRowShowQuantity(row)"
                  >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <rect x="4.5" y="5.5" width="15" height="13" rx="2.2"/>
                      <path d="M8 9.5h8M8 12.5h5M8 15.5h6"/>
                    </svg>
                    <i v-if="!rowShowQuantity(row)" class="row-qty-off-mark" aria-hidden="true">×</i>
                  </button>
                </td>
                <td v-if="fieldView('booking')" data-label="وقت‌دهی">
                  <button class="booking-table-cell" :class="{ enabled: row.bookingSetting?.booking_enabled }" type="button" title="بازکردن تنظیمات وقت‌دهی" @click.stop="openBookingSettings(row)">
                    <span class="booking-table-icon">{{ row.bookingSetting?.booking_enabled ? '✓' : '◷' }}</span>
                    <span><b>{{ row.bookingSetting?.booking_enabled ? 'فعال' : 'تنظیم نشده' }}</b><small>{{ row.bookingSetting?.booking_enabled ? 'مشاهده تنظیمات' : 'تنظیم وقت‌دهی' }}</small></span>
                  </button>
                </td>
                <td data-label="عملیات" class="mobile-service-actions">
                  <div class="row-actions">
                    <button v-if="can('inventory.create')" class="row-duplicate" type="button" title="کپی کامل خدمت" aria-label="کپی کامل خدمت" @click.stop="duplicateRow(row)">⧉</button>
                  <button v-if="can('inventory.delete')" class="row-remove" type="button" @click.stop="removeRow(row, index)">×</button>
                  </div>
                </td>
              </tr>

              <tr v-if="displayedRows.length === 0" class="inventory-empty-row">
                <td :colspan="inventoryColspan" class="empty-cell">
                  {{ inventoryEmptyMessage }}
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <!-- وقتی پایین جدول (و اسکرول افقی‌اش) بیرون از صفحه است، همین نوار پایین صفحه می‌ماند
             تا برای چپ و راست کردن ردیف‌های بالا لازم نباشد تا ته جدول برویم. -->
        <Teleport to="body">
          <div
            v-show="floatingHScroll.show"
            ref="inventoryFloatingHScroll"
            class="table-hscroll-float"
            dir="rtl"
            :style="floatingHScroll.style"
            aria-hidden="true"
            @scroll="syncTableFromFloatingHScroll"
          ><div :style="{ width: floatingHScroll.contentWidth + 'px' }"></div></div>
        </Teleport>
        </div>
      </section>

      <section v-if="inventoryView === 'chart'" class="chart-section">
        <div class="panel-head compact chart-head">
          <div class="chart-head-copy">
            <h3>نمای چارت خدمات {{ activeSectionName }}</h3>
            <p>فقط خدمت‌های فعال همین بخش نمایش داده می‌شوند؛ زرد یعنی نزدیک به حداقل و قرمز یعنی موجودی صفر.</p>
          </div>
          <button class="text-btn primary" type="button" @click="inventoryView = 'table'">
            رفتن به جدول
          </button>
          <h3>نمای خدمات بخش انتخاب‌شده</h3>
        </div>
        <div class="chart-box">
          <div v-for="item in chartData" :key="item.localId" class="bar-row">
            <div class="bar-label">{{ item.name || 'بدون نام' }}</div>
            <div class="bar-wrapper">
              <div
                class="bar"
                :class="chartStockClass(item)"
                :style="{ width: getBarWidth(item.chartStock) }"
              >
                {{ item.chartStock }}
              </div>
            </div>
          </div>
          <div v-if="chartData.length === 0" class="empty-state">موجودی فعالی برای نمایش وجود ندارد.</div>
        </div>
      </section>

      <section v-if="inventoryView === 'movements'" class="movement-page">
        <header class="panel-head">
          <div><h3>گردش موجودی {{ movementList.row?.name }}</h3><p>افزایش‌ها و کاهش‌های این آیتم با تاریخ و علت ثبت شده‌اند.</p></div>
          <button data-keep-enabled class="text-btn ghost" type="button" @click="closeMovementList">بازگشت به خدمات</button>
        </header>
        <div class="movement-filters">
          <label>
            از تاریخ
            <date-picker
              v-model="movementList.dateFrom"
              format="YYYY-MM-DD"
              display-format="jYYYY/jMM/jDD"
              input-class="movement-date-input"
              placeholder="انتخاب تاریخ"
              auto-submit
              color="#2563eb"
              popover-class="movement-date-picker-popover"
              append-to="body"
              @open="raiseMovementDatePicker"
            />
          </label>
          <label>
            تا تاریخ
            <date-picker
              v-model="movementList.dateTo"
              format="YYYY-MM-DD"
              display-format="jYYYY/jMM/jDD"
              input-class="movement-date-input"
              placeholder="انتخاب تاریخ"
              auto-submit
              color="#2563eb"
              popover-class="movement-date-picker-popover"
              append-to="body"
              @open="raiseMovementDatePicker"
            />
          </label>
          <button class="text-btn primary" type="button" @click="loadMovementList">اعمال فیلتر</button>
        </div>
        <div class="movement-summary"><article class="in">افزایش در بازه <strong>+{{ movementIncreaseTotal.toLocaleString('fa-IR') }}</strong></article><article class="out">کاهش در بازه <strong>{{ movementDecreaseTotal.toLocaleString('fa-IR') }}</strong></article><article>موجودی فعلی <strong>{{ Number(movementList.row?.stock || 0).toLocaleString('fa-IR') }}</strong></article></div>
        <div class="movement-table-wrap"><table class="movement-table"><thead><tr><th>تاریخ</th><th>نوع</th><th>تعداد</th><th>علت / توضیحات</th></tr></thead><tbody><tr v-for="item in movementList.items" :key="item.id" :class="Number(item.quantity) < 0 ? 'out' : 'in'"><td>{{ formatMovementDate(item.occurred_at) }}</td><td>{{ Number(item.quantity) < 0 ? 'کاهش موجودی' : 'افزایش موجودی' }}</td><td><b>{{ Number(item.quantity) > 0 ? '+' : '' }}{{ Number(item.quantity).toLocaleString('fa-IR') }}</b></td><td>{{ item.description || '-' }}</td></tr><tr v-if="!movementList.loading && !movementList.items.length"><td colspan="4" class="empty-cell">گردشی در این بازه ثبت نشده است.</td></tr></tbody></table><p v-if="movementList.loading" class="movement-loading">در حال دریافت گردش‌ها...</p></div>
      </section>

      <ServiceTagsManager v-if="inventoryView === 'service-tags'" @back="closeServiceTagsPage" @saved="syncServiceTagOptions" />
    </main>

    <div v-if="faceProblemsSettings.open" class="modal-backdrop" @click.self="closeFaceProblemsSettings">
      <section v-lock-controls="!can('beauty.manage')" class="commission-modal face-problems-modal" role="dialog" aria-modal="true" aria-labelledby="inventory-face-problems-title">
        <div class="modal-head">
          <div>
            <small>تنظیمات زیبایار</small>
            <h3 id="inventory-face-problems-title">مشکلات چهره</h3>
            <p>موارد این فهرست هنگام ثبت نقطه روی چهره در زیبایار نمایش داده می‌شوند.</p>
          </div>
          <button data-keep-enabled class="modal-close" type="button" aria-label="بستن" @click="closeFaceProblemsSettings">×</button>
        </div>
        <form class="face-problems-form" @submit.prevent="addFaceProblem">
          <input v-model.trim="faceProblemsSettings.draftInput" type="text" maxlength="160" placeholder="مثلاً لک یا افتادگی">
          <button class="text-btn primary" type="submit">افزودن</button>
        </form>
        <div class="face-problems-list" aria-label="فهرست مشکلات چهره">
          <span v-for="(problem, index) in faceProblemsSettings.draft" :key="`${problem}-${index}`">
            {{ problem }}
            <button type="button" :aria-label="`حذف ${problem}`" @click="removeFaceProblem(index)">×</button>
          </span>
          <p v-if="!faceProblemsSettings.draft.length" class="empty-state">هنوز مشکلی تعریف نشده است.</p>
        </div>
        <p v-if="faceProblemsSettings.error" class="face-problems-error">{{ faceProblemsSettings.error }}</p>
        <div class="modal-actions">
          <button data-keep-enabled class="text-btn ghost" type="button" @click="closeFaceProblemsSettings">انصراف</button>
          <button class="text-btn primary" type="button" :disabled="faceProblemsSettings.saving" @click="saveFaceProblems">
            {{ faceProblemsSettings.saving ? 'در حال ذخیره...' : 'ذخیره تغییرات' }}
          </button>
        </div>
      </section>
    </div>

    <div v-if="sectionCommissionModal.open" class="modal-backdrop" @click.self="closeSectionCommissionModal">
      <div v-lock-controls="!can('inventory.section_commission.edit')" class="commission-modal" role="dialog" aria-modal="true">
        <div class="modal-head">
          <div>
            <h3>{{ sectionCommissionModalTitle(sectionCommissionModal.section) }}</h3>
            <p>پورسانت عمومی این سطح، یا پورسانت اختصاصی برای پزشک/پرسنل/کاربر (مثل خدمت).</p>
          </div>
          <button data-keep-enabled class="modal-close" type="button" @click="closeSectionCommissionModal">×</button>
        </div>

        <section class="section-general-commission-box" aria-label="پورسانت عمومی بخش">
          <div class="person-commission-head">
            <strong>پورسانت عمومی</strong>
            <span>برای همه، مگر استثنای شخصی</span>
          </div>
          <div class="modal-grid section-commission-modes">
            <label>
              <input v-model="sectionCommissionModal.mode" type="radio" value="inherit">
              بدون قانون عمومی
            </label>
            <label>
              <input v-model="sectionCommissionModal.mode" type="radio" value="percent">
              درصدی
            </label>
            <label>
              <input v-model="sectionCommissionModal.mode" type="radio" value="fixed">
              مبلغ ثابت
            </label>
          </div>
          <div v-if="sectionCommissionModal.mode !== 'inherit'" class="modal-grid">
            <label>
              مقدار
              <input
                v-if="sectionCommissionModal.mode === 'fixed'"
                :value="formatMoneyInput(sectionCommissionModal.value)"
                type="text"
                inputmode="numeric"
                placeholder="مثلاً ۳۰۰,۰۰۰"
                @input="onFixedCommissionInput($event, sectionCommissionModal)"
              >
              <input v-else v-model.number="sectionCommissionModal.value" type="number" min="0" placeholder="مثلاً ۱۰">
            </label>
          </div>
          <div class="modal-preview">
            <span>{{ sectionCommissionModal.mode === 'inherit' ? 'ارث از بخش والد / پیش‌فرض پزشک' : 'قانون عمومی این ردیف' }}</span>
            <strong>{{ sectionCommissionModal.mode === 'inherit' ? 'بدون قانون عمومی' : commissionLabel(sectionCommissionModal.mode, sectionCommissionModal.value) }}</strong>
          </div>
        </section>

        <section class="person-commission-box section-person-commission-box" aria-label="پورسانت اختصاصی شخص">
          <div class="person-commission-head">
            <strong>پورسانت اختصاصی شخص</strong>
            <span>{{ sectionCommissionModal.section?.name || 'این بخش' }}</span>
          </div>
          <div class="commission-form">
            <select v-model="sectionCommissionPersonKey">
              <option value="">انتخاب پزشک، پرسنل یا کاربر</option>
              <optgroup label="پزشکان">
                <option v-for="doctor in doctors" :key="`section-doctor-${doctor.id}`" :value="`doctor:${doctor.id}`">{{ doctor.name }}</option>
              </optgroup>
              <optgroup label="پرسنل">
                <option v-for="person in staff" :key="`section-staff-${person.id}`" :value="`staff:${person.id}`">{{ person.name }}</option>
              </optgroup>
              <optgroup label="کاربران سیستم">
                <option v-for="user in users" :key="`section-user-${user.id}`" :value="`user:${user.id}`">{{ user.name }}</option>
              </optgroup>
            </select>
            <select v-model="sectionCommissionDraft.type">
              <option value="percent">درصد</option>
              <option value="fixed">مبلغ</option>
            </select>
            <input
              v-if="sectionCommissionDraft.type === 'fixed'"
              :value="formatMoneyInput(sectionCommissionDraft.value)"
              type="text"
              inputmode="numeric"
              placeholder="مثلاً ۲۰۰,۰۰۰"
              @input="onFixedCommissionInput($event, sectionCommissionDraft)"
            >
            <input v-else v-model.number="sectionCommissionDraft.value" type="number" min="0" placeholder="مقدار">
            <button class="text-btn primary" type="button" @click="addSectionCommission">ثبت شخصی</button>
          </div>
          <div class="commission-list compact">
            <div
              v-for="commission in (sectionCommissionModal.section?.commissions || [])"
              :key="commission.id || `${commission.recipient_type}-${commission.recipient_id}`"
              class="commission-item"
            >
              <div>
                <strong>{{ recipientTypeLabel(commission.recipient_type) }}</strong>
                <span>{{ commission.recipient_name }}</span>
              </div>
              <b>{{ commissionLabel(commission.commission_type, commission.commission_value) }}</b>
              <button
                class="commission-delete"
                type="button"
                :disabled="commissionDeleting"
                :aria-label="`حذف پورسانت ${commission.recipient_name}`"
                @click="removeSectionCommission(commission)"
              >حذف</button>
            </div>
            <div v-if="!(sectionCommissionModal.section?.commissions || []).length" class="empty-state">پورسانت اختصاصی ثبت نشده است.</div>
          </div>
        </section>

        <div class="modal-actions">
          <button data-keep-enabled class="text-btn ghost" type="button" @click="closeSectionCommissionModal">انصراف</button>
          <button
            v-if="sectionHasGeneralCommissionRule(sectionCommissionModal.section)"
            class="text-btn ghost danger"
            type="button"
            @click="clearSectionCommissionRule"
          >حذف قانون عمومی</button>
          <button class="text-btn primary" type="button" @click="saveSectionCommissionModal">ذخیره</button>
        </div>
      </div>
    </div>

    <div v-if="bulkPriceModal.open" class="modal-backdrop" @click.self="closeBulkPriceModal">
      <section class="commission-modal bulk-price-modal" role="dialog" aria-modal="true" aria-labelledby="bulk-price-modal-title">
        <div class="modal-head">
          <div>
            <small>تغییر تعرفه زیربخش</small>
            <h3 id="bulk-price-modal-title">افزایش گروهی قیمت و هزینه</h3>
            <p>
              زیربخش <b>{{ bulkPriceSectionPath }}</b>
              · {{ bulkPriceActiveRows.length.toLocaleString('fa-IR') }} خدمت فعال
              <span v-if="bulkPriceInactiveCount > 0">
                ({{ bulkPriceInactiveCount.toLocaleString('fa-IR') }} خدمت غیرفعال بدون تغییر)
              </span>
            </p>
          </div>
          <button data-keep-enabled class="modal-close" type="button" aria-label="بستن" @click="closeBulkPriceModal">×</button>
        </div>

        <template v-if="bulkPriceModal.step === 'form'">
          <div v-if="!bulkPriceActiveRows.length" class="bulk-price-empty-alert">
            در این زیربخش هیچ خدمت فعالی برای افزایش قیمت وجود ندارد.
          </div>

          <div class="bulk-price-section">
            <span class="bulk-price-label">۱. روش افزایش</span>
            <div class="modal-grid section-commission-modes bulk-price-modes">
              <label>
                <input v-model="bulkPriceModal.method" type="radio" value="percent" @change="onBulkPriceMethodChange">
                درصدی
              </label>
              <label>
                <input v-model="bulkPriceModal.method" type="radio" value="fixed" @change="onBulkPriceMethodChange">
                مبلغ ثابت
              </label>
            </div>
          </div>

          <div class="bulk-price-section">
            <label class="bulk-price-input-label" for="bulk-price-value-input">
              {{ bulkPriceModal.method === 'percent' ? '۲. درصد افزایش' : '۲. مبلغ افزایش (تومان)' }}
            </label>
            <div class="bulk-price-input-wrap">
              <input
                v-if="bulkPriceModal.method === 'fixed'"
                id="bulk-price-value-input"
                :value="formatMoneyInput(bulkPriceModal.fixedAmount)"
                type="text"
                inputmode="numeric"
                placeholder="مثلاً ۵۰۰,۰۰۰"
                @input="onBulkFixedAmountInput"
              >
              <input
                v-else
                id="bulk-price-value-input"
                :value="bulkPriceModal.percentInput"
                type="text"
                inputmode="decimal"
                placeholder="مثلاً ۵ یا ۷.۵"
                @input="onBulkPercentInput"
              >
              <span class="bulk-price-unit">{{ bulkPriceModal.method === 'percent' ? 'درصد (٪)' : 'تومان' }}</span>
            </div>
            <p v-if="bulkPriceValueError" class="bulk-price-field-error">{{ bulkPriceValueError }}</p>
            <small v-else class="bulk-price-hint">
              {{ bulkPriceModal.method === 'percent'
                ? 'در حالت درصدی، مبلغ هر ستون انتخاب‌شده با گرد کردن به نزدیک‌ترین عدد صحیح (تومان) محاسبه می‌شود.'
                : 'مبلغ ثابت به مقدار فعلی هر ستون انتخاب‌شده برای هر خدمت اضافه می‌شود.' }}
            </small>
          </div>

          <div class="bulk-price-section">
            <span class="bulk-price-label">۳. ستون‌های مشمول افزایش</span>
            <div class="bulk-price-columns">
              <label class="bulk-price-check" :class="{ checked: bulkPriceModal.applyPrice, disabled: !can('inventory.price.edit') }">
                <input v-model="bulkPriceModal.applyPrice" type="checkbox" :disabled="!can('inventory.price.edit')">
                <span>
                  <b>قیمت کالا / خدمت <small class="toman-unit">(تومان)</small></b>
                  <small>{{ can('inventory.price.edit') ? 'اعمال روی ستون قیمت فروش خدمات' : 'مجوز ویرایش قیمت ندارید' }}</small>
                </span>
              </label>
              <label class="bulk-price-check" :class="{ checked: bulkPriceModal.applyCost, disabled: !can('inventory.cost.edit') }">
                <input v-model="bulkPriceModal.applyCost" type="checkbox" :disabled="!can('inventory.cost.edit')">
                <span>
                  <b>هزینه مواد <small class="toman-unit">(تومان)</small></b>
                  <small>{{ can('inventory.cost.edit') ? 'اعمال روی ستون هزینه مواد مصرفی' : 'مجوز ویرایش هزینه مواد ندارید' }}</small>
                </span>
              </label>
            </div>
            <p v-if="!bulkPriceModal.applyPrice && !bulkPriceModal.applyCost" class="bulk-price-field-error">
              حداقل یکی از دو ستون را انتخاب کنید.
            </p>
          </div>

          <div v-if="bulkPriceFormValid && bulkPricePreviewRows.length" class="bulk-price-preview-box">
            <div class="bulk-price-preview-head">
              <strong>پیش‌نمایش تغییرات ({{ bulkPriceActiveRows.length.toLocaleString('fa-IR') }} خدمت فعال)</strong>
              <span>{{ bulkPriceMethodSummary }}</span>
            </div>
            <table class="bulk-price-preview-table">
              <thead>
                <tr>
                  <th>خدمت</th>
                  <th v-if="bulkPriceModal.applyPrice">قیمت کالا / خدمت <small class="toman-unit">(تومان)</small></th>
                  <th v-if="bulkPriceModal.applyCost">هزینه مواد <small class="toman-unit">(تومان)</small></th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="sample in bulkPricePreviewRows.slice(0, 3)" :key="`preview-${sample.id}`">
                  <td>{{ sample.name || 'بدون نام' }}</td>
                  <td v-if="bulkPriceModal.applyPrice">
                    <s>{{ formatNumberWithCommas(sample.oldAmount) }}</s>
                    <b>← {{ formatNumberWithCommas(sample.newAmount) }}</b>
                  </td>
                  <td v-if="bulkPriceModal.applyCost">
                    <s>{{ formatNumberWithCommas(sample.oldPrice) }}</s>
                    <b>← {{ formatNumberWithCommas(sample.newPrice) }}</b>
                  </td>
                </tr>
              </tbody>
            </table>
            <small v-if="bulkPricePreviewRows.length > 3" class="bulk-price-more-note">
              و {{ (bulkPricePreviewRows.length - 3).toLocaleString('fa-IR') }} خدمت دیگر در همین زیربخش
            </small>
          </div>

          <div class="modal-actions">
            <button data-keep-enabled class="text-btn ghost" type="button" @click="closeBulkPriceModal">انصراف</button>
            <button
              class="text-btn primary"
              type="button"
              :disabled="!bulkPriceFormValid"
              @click="proceedBulkPriceConfirm"
            >ادامه و تأیید نهایی</button>
          </div>

          <div class="bulk-price-history">
            <div class="bulk-price-history-head">
              <strong>آخرین افزایش‌های گروهی این زیربخش</strong>
              <small>گزارش کامل در بخش «سوابق» نیز قابل مشاهده است</small>
            </div>
            <p v-if="bulkPriceModal.historyLoading" class="bulk-price-history-empty">در حال دریافت سوابق...</p>
            <p v-else-if="!bulkPriceModal.history.length" class="bulk-price-history-empty">هنوز افزایش گروهی برای این زیربخش ثبت نشده است.</p>
            <ul v-else class="bulk-price-history-list">
              <li v-for="entry in bulkPriceModal.history.slice(0, 5)" :key="`bp-hist-${entry.id}`">
                <div class="bulk-price-history-row">
                  <div>
                    <b>{{ entry.method === 'percent' ? `+${Number(entry.value || 0).toLocaleString('fa-IR')}٪` : `+${formatNumberWithCommas(entry.value)} تومان` }}</b>
                    <span>{{ (entry.column_labels || []).join(' و ') }} · {{ Number(entry.updated_count || 0).toLocaleString('fa-IR') }} خدمت</span>
                  </div>
                  <div class="bulk-price-history-meta">
                    <small>{{ entry.user_name || 'سیستم' }} · {{ formatMovementDate(entry.created_at) }}</small>
                    <button
                      type="button"
                      class="bulk-price-history-toggle"
                      @click="bulkPriceModal.expandedHistoryId = bulkPriceModal.expandedHistoryId === entry.id ? null : entry.id"
                    >{{ bulkPriceModal.expandedHistoryId === entry.id ? 'بستن جزئیات' : 'جزئیات' }}</button>
                  </div>
                </div>
                <table v-if="bulkPriceModal.expandedHistoryId === entry.id && (entry.items || []).length" class="bulk-price-preview-table compact">
                  <thead>
                    <tr>
                      <th>خدمت</th>
                      <th v-if="entry.apply_price">قیمت کالا <small class="toman-unit">(تومان)</small></th>
                      <th v-if="entry.apply_cost">هزینه مواد <small class="toman-unit">(تومان)</small></th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr v-for="item in entry.items" :key="`hist-item-${entry.id}-${item.inventory_id}`">
                      <td>{{ item.name || 'بدون نام' }}</td>
                      <td v-if="entry.apply_price">
                        <s>{{ item.old_amount !== null ? formatNumberWithCommas(item.old_amount) : '-' }}</s>
                        <b>← {{ item.new_amount !== null ? formatNumberWithCommas(item.new_amount) : '-' }}</b>
                      </td>
                      <td v-if="entry.apply_cost">
                        <s>{{ item.old_price !== null ? formatNumberWithCommas(item.old_price) : '-' }}</s>
                        <b>← {{ item.new_price !== null ? formatNumberWithCommas(item.new_price) : '-' }}</b>
                      </td>
                    </tr>
                  </tbody>
                </table>
              </li>
            </ul>
          </div>
        </template>

        <template v-else>
          <div class="bulk-price-confirm-card">
            <div class="bulk-price-confirm-title">تأیید نهایی اعمال افزایش گروهی</div>
            <p class="bulk-price-confirm-desc">
              لطفاً جزئیات زیر را پیش از ثبت نهایی بررسی کنید. این تغییر فقط روی تعرفهٔ خدمات فعال همین زیربخش اعمال می‌شود و مبالغ نوبت‌ها و پرداخت‌های قبلی تغییری نمی‌کند.
            </p>
            <dl class="bulk-price-confirm-summary">
              <div>
                <dt>زیربخش</dt>
                <dd>{{ bulkPriceSectionPath }}</dd>
              </div>
              <div>
                <dt>ستون‌های تغییریافته</dt>
                <dd>{{ bulkPriceSelectedColumnsLabel }}</dd>
              </div>
              <div>
                <dt>روش و مقدار افزایش</dt>
                <dd>{{ bulkPriceMethodSummary }}</dd>
              </div>
              <div>
                <dt>تعداد خدمات مشمول</dt>
                <dd>
                  {{ bulkPriceActiveRows.length.toLocaleString('fa-IR') }} خدمت فعال
                  <span v-if="bulkPriceInactiveCount > 0">
                    ({{ bulkPriceInactiveCount.toLocaleString('fa-IR') }} خدمت غیرفعال بدون تغییر)
                  </span>
                </dd>
              </div>
            </dl>

            <div v-if="bulkPricePreviewRows.length" class="bulk-price-confirm-preview">
              <table class="bulk-price-preview-table">
                <thead>
                  <tr>
                    <th>نام خدمت</th>
                    <th v-if="bulkPriceModal.applyPrice">قیمت کالا / خدمت (قبل ← بعد) <small class="toman-unit">(تومان)</small></th>
                    <th v-if="bulkPriceModal.applyCost">هزینه مواد (قبل ← بعد) <small class="toman-unit">(تومان)</small></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="sample in bulkPricePreviewRows.slice(0, 5)" :key="`confirm-${sample.id}`">
                    <td>{{ sample.name || 'بدون نام' }}</td>
                    <td v-if="bulkPriceModal.applyPrice">
                      <s>{{ formatNumberWithCommas(sample.oldAmount) }}</s>
                      <b>← {{ formatNumberWithCommas(sample.newAmount) }} تومان</b>
                    </td>
                    <td v-if="bulkPriceModal.applyCost">
                      <s>{{ formatNumberWithCommas(sample.oldPrice) }}</s>
                      <b>← {{ formatNumberWithCommas(sample.newPrice) }} تومان</b>
                    </td>
                  </tr>
                </tbody>
              </table>
              <small v-if="bulkPricePreviewRows.length > 5" class="bulk-price-more-note">
                و {{ (bulkPricePreviewRows.length - 5).toLocaleString('fa-IR') }} خدمت دیگر
              </small>
            </div>
          </div>

          <div class="modal-actions">
            <button data-keep-enabled class="text-btn ghost" type="button" :disabled="bulkPriceModal.saving" @click="bulkPriceModal.step = 'form'">بازگشت و ویرایش</button>
            <button
              class="text-btn primary"
              type="button"
              :disabled="bulkPriceModal.saving"
              @click="confirmBulkPriceIncrease"
            >{{ bulkPriceModal.saving ? 'در حال اعمال...' : 'تأیید و اعمال افزایش قیمت' }}</button>
          </div>
        </template>
      </section>
    </div>

    <div v-if="showDefaultCommissionModal" class="modal-backdrop" @click.self="closeDefaultCommissionModal">
      <div v-lock-controls="!can('inventory.item_commission.edit')" class="commission-modal" role="dialog" aria-modal="true">
        <div class="modal-head">
          <div>
            <h3>ثبت پورسانت</h3>
            <p>{{ commissionScopeSubtitle }}</p>
          </div>
          <button data-keep-enabled class="modal-close" type="button" @click="closeDefaultCommissionModal">×</button>
        </div>

        <div class="modal-grid">
          <label>
            نوع واریز پاداش
            <select v-model="defaultCommissionDraft.type">
              <option value="percent">درصدی</option>
              <option value="fixed">مبلغ ثابت</option>
            </select>
          </label>

          <label>
            مقدار
            <input v-if="defaultCommissionDraft.type === 'fixed'" :value="formatMoneyInput(defaultCommissionDraft.value)" type="text" inputmode="numeric" placeholder="مثلاً ۲۰۰,۰۰۰" @input="onFixedCommissionInput($event, defaultCommissionDraft)">
            <input v-else v-model.number="defaultCommissionDraft.value" type="number" min="0" placeholder="مثلا 10">
          </label>
        </div>

        <div class="modal-preview">
          <span>{{ commissionScopeRows.length }} آیتم شامل می‌شود</span>
          <strong>{{ commissionLabel(defaultCommissionDraft.type, defaultCommissionDraft.value) }}</strong>
        </div>

        <section v-if="savedCommissionRows.length" class="saved-commission-list" aria-label="پورسانت‌های ثبت‌شده">
          <div class="person-commission-head">
            <strong>پورسانت‌های ثبت‌شده</strong>
            <span>حذف، درصد و مبلغ را از همان خدمت برمی‌دارد</span>
          </div>
          <div class="commission-list compact">
            <div v-for="entry in savedCommissionRows" :key="entry.key" class="commission-item" :class="{ 'is-global': entry.global }">
              <div>
                <strong>{{ entry.title }}</strong>
                <span>{{ entry.detail }}</span>
              </div>
              <b>{{ entry.mixed ? 'چند مقدار' : commissionLabel(entry.type, entry.value) }}</b>
              <button
                class="commission-delete"
                type="button"
                :disabled="commissionDeleting"
                :aria-label="`حذف ${entry.title}`"
                @click="deleteSavedCommission(entry)"
              >حذف</button>
            </div>
          </div>
        </section>

        <section v-if="selectedRow && bulkCommission.target === 'item'" class="person-commission-box">
          <div class="person-commission-head">
            <strong>پورسانت اختصاصی شخص</strong>
            <span>{{ selectedRow.name || 'آیتم انتخاب‌شده' }}</span>
          </div>
          <div class="commission-form">
            <select v-model="commissionPersonKey">
              <option value="">انتخاب پزشک، پرسنل یا کاربر</option>
              <optgroup label="پزشکان">
                <option v-for="doctor in doctors" :key="`doctor-${doctor.id}`" :value="`doctor:${doctor.id}`">{{ doctor.name }}</option>
              </optgroup>
              <optgroup label="پرسنل">
                <option v-for="person in staff" :key="`staff-${person.id}`" :value="`staff:${person.id}`">{{ person.name }}</option>
              </optgroup>
              <optgroup label="کاربران سیستم">
                <option v-for="user in users" :key="`user-${user.id}`" :value="`user:${user.id}`">{{ user.name }}</option>
              </optgroup>
            </select>
            <select v-model="commissionDraft.type">
              <option value="percent">درصد</option>
              <option value="fixed">مبلغ</option>
            </select>
            <input v-if="commissionDraft.type === 'fixed'" :value="formatMoneyInput(commissionDraft.value)" type="text" inputmode="numeric" placeholder="مثلاً ۲۰۰,۰۰۰" @input="onFixedCommissionInput($event, commissionDraft)">
            <input v-else v-model.number="commissionDraft.value" type="number" min="0" placeholder="مقدار">
            <button class="text-btn primary" type="button" @click="addCommission">ثبت شخصی</button>
          </div>
          <div class="commission-list compact">
            <div v-for="commission in selectedRow.commissions" :key="commission.id || `${commission.recipient_type}-${commission.recipient_id}`" class="commission-item">
              <div><strong>{{ recipientTypeLabel(commission.recipient_type) }}</strong><span>{{ commission.recipient_name }}</span></div>
              <b>{{ commissionLabel(commission.commission_type, commission.commission_value) }}</b>
              <button class="commission-delete" type="button" :disabled="commissionDeleting" :aria-label="`حذف پورسانت ${commission.recipient_name}`" @click="removeCommission(commission)">حذف</button>
            </div>
            <div v-if="!selectedRow.commissions.length" class="empty-state">پورسانت اختصاصی ثبت نشده است.</div>
          </div>
        </section>

        <div class="modal-actions">
          <button data-keep-enabled class="text-btn ghost" type="button" @click="closeDefaultCommissionModal">انصراف</button>
          <button class="text-btn primary" type="button" :disabled="!commissionScopeRows.length" @click="saveDefaultCommissionModal">{{ bulkCommission.target === 'group' ? 'ثبت پورسانت کلی گروه' : 'ثبت پورسانت' }}</button>
        </div>
      </div>
    </div>

    <div v-if="stockMovement.open" class="modal-backdrop sm-backdrop" @click.self="closeStockMovement">
      <section v-lock-controls="!can('inventory.stock.edit')" class="sm-modal" :class="stockMovement.direction" role="dialog" aria-modal="true" aria-labelledby="sm-title">
        <header class="sm-head">
          <span class="sm-head-icon" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 8 12 3 3 8v8l9 5 9-5V8Z"/><path d="m3 8 9 5 9-5"/><path d="M12 13v8"/></svg>
          </span>
          <div class="sm-head-text">
            <h3 id="sm-title">گردش موجودی</h3>
            <p :title="stockMovement.row?.name">{{ stockMovement.row?.name || 'کالا / خدمت' }}</p>
          </div>
          <button data-keep-enabled class="sm-close" type="button" aria-label="بستن" title="بستن" @click="closeStockMovement">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>
          </button>
        </header>

        <div class="sm-body">
          <div class="sm-stock">
            <div class="sm-stock-card">
              <span>موجودی فعلی</span>
              <strong :class="stockMovementPreview.currentClass">{{ stockMovementPreview.current.toLocaleString('fa-IR') }}</strong>
              <small>حداقل: {{ stockMovementPreview.min.toLocaleString('fa-IR') }}</small>
            </div>
            <span class="sm-stock-arrow" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5"/><path d="m11 6-6 6 6 6"/></svg>
            </span>
            <div class="sm-stock-card next" :class="{ empty: !stockMovementPreview.quantity, invalid: stockMovementPreview.next < 0 }">
              <span>پس از ثبت</span>
              <strong>{{ stockMovementPreview.quantity ? stockMovementPreview.next.toLocaleString('fa-IR') : '—' }}</strong>
              <small v-if="stockMovementPreview.next < 0">بیشتر از موجودی فعلی است</small>
              <small v-else-if="stockMovementPreview.quantity"><bdi dir="ltr">{{ stockMovement.direction === 'increase' ? '+' : '−' }}{{ stockMovementPreview.quantity.toLocaleString('fa-IR') }}</bdi> عدد</small>
              <small v-else>تعداد را وارد کنید</small>
            </div>
          </div>

          <div class="sm-direction" role="radiogroup" aria-label="نوع گردش">
            <button type="button" role="radio" class="in" :class="{ active: stockMovement.direction === 'increase' }" :aria-checked="stockMovement.direction === 'increase'" @click="stockMovement.direction = 'increase'">
              <i aria-hidden="true">+</i>
              <span><b>افزایش موجودی</b><small>خرید یا ورود کالا</small></span>
            </button>
            <button type="button" role="radio" class="out" :class="{ active: stockMovement.direction === 'decrease' }" :aria-checked="stockMovement.direction === 'decrease'" @click="stockMovement.direction = 'decrease'">
              <i aria-hidden="true">−</i>
              <span><b>کاهش موجودی</b><small>مصرف، خرابی یا اصلاح شمارش</small></span>
            </button>
          </div>

          <div class="sm-fields">
            <div class="sm-field">
              <label for="sm-quantity">تعداد</label>
              <div class="sm-qty">
                <button type="button" aria-label="یکی کمتر" :disabled="!stockMovement.quantity || stockMovement.quantity <= 1" @click="stepStockMovement(-1)">−</button>
                <input id="sm-quantity" v-model.number="stockMovement.quantity" type="number" inputmode="numeric" min="1" step="1" placeholder="۰" @input="sanitizeStockInput($event, stockMovement, 'quantity')" @keydown.enter.prevent="saveStockMovement">
                <button type="button" aria-label="یکی بیشتر" @click="stepStockMovement(1)">+</button>
              </div>
            </div>
            <div class="sm-field">
              <label for="sm-description">توضیحات <small>(اختیاری)</small></label>
              <textarea id="sm-description" v-model.trim="stockMovement.description" rows="2" placeholder="مثلاً خرید جدید یا اصلاح شمارش"></textarea>
            </div>
          </div>

          <div class="sm-history">
            <div class="sm-history-head">
              <strong>آخرین گردش‌ها</strong>
              <button type="button" @click="openMovementList(stockMovement.row)">لیست کامل ←</button>
            </div>
            <p v-if="stockMovement.loading" class="sm-history-empty"><span class="sm-spinner" aria-hidden="true"></span>در حال دریافت...</p>
            <p v-else-if="!stockMovement.history.length" class="sm-history-empty">هنوز گردشی ثبت نشده است.</p>
            <ul v-else>
              <li v-for="movement in stockMovement.history.slice(0, 4)" :key="movement.id" :class="Number(movement.quantity) < 0 ? 'out' : 'in'">
                <b>{{ Number(movement.quantity) > 0 ? '+' : '' }}{{ Number(movement.quantity).toLocaleString('fa-IR') }}</b>
                <span>{{ movement.description || (Number(movement.quantity) < 0 ? 'کاهش موجودی' : 'افزایش موجودی') }}</span>
                <time>{{ formatMovementDate(movement.occurred_at) }}</time>
              </li>
            </ul>
          </div>
        </div>

        <footer class="sm-actions">
          <button data-keep-enabled class="sm-btn ghost" type="button" @click="closeStockMovement">انصراف</button>
          <button class="sm-btn primary" :disabled="stockMovement.saving || !stockMovement.quantity || stockMovementPreview.next < 0" type="button" @click="saveStockMovement">
            <span v-if="stockMovement.saving" class="sm-spinner light" aria-hidden="true"></span>
            {{ stockMovement.saving ? 'در حال ثبت...' : stockMovement.direction === 'increase' ? 'ثبت افزایش موجودی' : 'ثبت کاهش موجودی' }}
          </button>
        </footer>
      </section>
    </div>

    <div v-if="defaultAddonsModal.open" class="modal-backdrop" @click.self="closeDefaultAddonsModal">
      <section v-lock-controls="!can('inventory.update')" class="commission-modal inventory-addons-modal" role="dialog" aria-modal="true" aria-label="انتخاب جانبی‌ها">
        <div class="modal-head"><div><h3>جانبی‌های پیش‌فرض</h3><p>{{ defaultAddonsModal.row?.name || 'کالا / خدمت' }}</p></div><button data-keep-enabled class="modal-close" type="button" @click="closeDefaultAddonsModal">×</button></div>
        <select v-if="defaultAddonsModal.globalMode" v-model="defaultAddonsModal.parentLocalId" class="inventory-addons-parent" @change="changeDefaultAddonsParent">
          <option v-for="item in rows.filter(item => item.name)" :key="item.localId" :value="item.localId">{{ item.name }}</option>
        </select>
        <input v-model.trim="defaultAddonsModal.query" class="inventory-addons-search" type="search" placeholder="جست‌وجوی خدمت در خدمات">
        <p class="inventory-addons-help">با انتخاب این کالا/خدمت در وقت‌دهی، موارد انتخاب‌شده به‌صورت پیش‌فرض افزوده می‌شوند.</p>
        <div class="inventory-addons-list">
          <label v-for="item in filteredDefaultAddonOptions" :key="item.id" class="inventory-addon-option">
            <input type="checkbox" :checked="isDefaultAddonSelected(item)" @change="toggleDefaultAddon(item)">
            <span><strong>{{ item.name || 'کالای بدون نام' }}</strong><small>قیمت: {{ formatNumberWithCommas(item.amount) }} تومان · موجودی: {{ Number(item.stock || 0).toLocaleString('fa-IR') }}</small></span>
          </label>
          <p v-if="!filteredDefaultAddonOptions.length" class="inventory-addons-empty">کالای فعال دیگری برای انتخاب پیدا نشد.</p>
        </div>
        <div class="modal-actions"><button data-keep-enabled class="text-btn ghost" type="button" @click="closeDefaultAddonsModal">انصراف</button><button class="text-btn primary" type="button" @click="saveDefaultAddonsModal">ثبت جانبی‌ها</button></div>
      </section>
    </div>

    <div v-if="addonManager.open" class="modal-backdrop" @click.self="closeAddonManager">
      <section v-lock-controls="!can('inventory.update')" class="commission-modal addon-manager-modal" role="dialog" aria-modal="true"><div class="modal-head"><div><h3>مدیریت جانبی‌ها</h3><p>برای هر جانبی قیمت، هزینه مواد و موجودی مستقل ثبت کنید. «اضافه به مبلغ» خاموش باشد، هزینهٔ جانبی داخل مبلغ خود خدمت حساب می‌شود و به مبلغ بیمار اضافه نمی‌شود.</p></div><button data-keep-enabled class="modal-close" type="button" @click="closeAddonManager">×</button></div><div class="addon-manager-table"><div class="addon-manager-row addon-manager-head"><span>نام جانبی</span><span>قیمت کالا <small class="toman-unit">(تومان)</small></span><span>اضافه به مبلغ</span><span>هزینه مواد <small class="toman-unit">(تومان)</small></span><span>موجودی</span><span>حداقل</span><span>فعال</span><span></span></div><div v-for="(item,index) in addonManager.items" :key="item._key" class="addon-manager-row"><input v-model.trim="item.name" placeholder="مثلاً ژل بی‌حسی"><input v-model.number="item.amount" type="number" min="0"><label class="addon-active addon-charge" :title="item.charge_patient ? 'مبلغ این جانبی جدا به مبلغ نوبت بیمار اضافه می‌شود' : 'مبلغ این جانبی داخل مبلغ خدمت است و اضافه نمی‌شود'"><input v-model="item.charge_patient" type="checkbox"><span>{{ item.charge_patient ? 'اضافه شود' : 'داخل خدمت' }}</span></label><input v-model.number="item.price" type="number" min="0"><div><input v-model.number="item.stock" type="number" min="0" step="1" @input="sanitizeStockInput($event, item, 'stock')"><label><input v-model="item.track_stock" type="checkbox"> پیگیری موجودی</label></div><input v-model.number="item.min_stock" type="number" min="0" step="1" @input="sanitizeStockInput($event, item, 'min_stock')"><label class="addon-active"><input v-model="item.active" type="checkbox"><span>فعال</span></label><button class="addon-delete" type="button" title="حذف" @click="addonManager.items.splice(index,1)">×</button></div><p v-if="!addonManager.items.length" class="inventory-addons-empty">هنوز جانبی تعریف نشده است.</p></div><button class="text-btn ghost addon-add-btn" type="button" @click="addAddonDefinition">+ افزودن جانبی</button><div class="modal-actions"><button data-keep-enabled class="text-btn ghost" type="button" @click="closeAddonManager">انصراف</button><button class="text-btn primary" type="button" @click="saveAddonManager">ذخیره جانبی‌ها</button></div></section>
    </div>

    <div v-if="bookingModal.open" class="modal-backdrop" @click.self="closeBookingSettings">
      <section v-lock-controls="!can('inventory.booking.edit')" class="commission-modal booking-settings-modal booking-wizard" role="dialog" aria-modal="true">
        <div class="booking-hero"><div class="booking-hero-icon">◷</div><div><h3>تنظیمات وقت‌دهی خدمت</h3><p><b>خدمت:</b> {{ bookingModal.row?.name || 'بدون نام' }} <span class="booking-status-pill" :class="{on: bookingModal.settings.booking_enabled}">{{ bookingModal.settings.booking_enabled ? 'فعال' : 'غیرفعال' }}</span></p></div><button v-if="bookingModal.settings.booking_enabled" class="booking-disable-btn" type="button" @click="confirmDisableBooking">غیرفعال‌کردن</button><button data-keep-enabled class="modal-close" type="button" @click="closeBookingSettings">×</button></div>
        <p v-if="bookingModal.loading" class="inventory-addons-empty">در حال دریافت تنظیمات...</p>
        <template v-else-if="!bookingModal.settings.booking_enabled">
          <div class="booking-off-state"><div class="booking-off-art">⏱</div><h4>وقت‌دهی این خدمت هنوز فعال نیست</h4><p>با فعال‌کردن وقت‌دهی، می‌توانید پزشک‌ها، روزهای حضور، ساعت کاری و قوانین رزرو را تنظیم کنید.</p><button class="booking-primary-btn" type="button" @click="bookingModal.settings.booking_enabled = true; bookingModal.step = 1">فعال‌کردن وقت‌دهی</button></div>
          <div class="modal-actions"><button data-keep-enabled class="text-btn ghost" type="button" @click="closeBookingSettings">بستن</button><button class="text-btn primary" type="button" :disabled="bookingModal.saving" @click="saveBookingSettings">{{ bookingModal.saving ? 'در حال ذخیره...' : 'ذخیره وضعیت' }}</button></div>
        </template>
        <template v-else>
          <div class="booking-steps"><button v-for="item in [{id:1,title:'تنظیمات پایه',icon:'⚙'},{id:2,title:'منابع وقت‌دهی',icon:'♙'},{id:3,title:'روز و ساعت حضور',icon:'▦'},{id:4,title:'رزرو آنلاین',icon:'◎'}]" :key="item.id" type="button" :class="{active: bookingModal.step === item.id, done: bookingModal.step > item.id}" @click="bookingModal.step = item.id"><span>{{ bookingModal.step > item.id ? '✓' : item.icon }}</span><small>{{ item.title }}</small></button></div>
          <div v-if="bookingModal.step === 1" class="booking-pane"><div class="booking-pane-title"><div><h4>قوانین اصلی خدمت</h4><p>مشخص کنید این خدمت چگونه در تقویم مدیریت شود.</p></div><span class="booking-number">۱</span></div><div class="booking-card-grid"><label>فاصله بین نوبت‌ها (دقیقه)<input v-model.number="bookingModal.settings.slot_interval_minutes" type="number" min="5" placeholder="از تنظیمات کلینیک"></label><label>انتخاب پزشک یا اپراتور<select v-model="bookingModal.settings.assignment_mode"><option value="auto">انتخاب خودکار توسط سیستم</option><option value="manual">انتخاب دستی توسط منشی</option></select></label><label class="booking-toggle"><input v-model="bookingModal.settings.use_default_schedule" type="checkbox"><span><b>برنامه پیش‌فرض کلینیک</b><small>اگر برنامه اختصاصی نداشته باشد</small></span></label><label class="booking-toggle"><input v-model="bookingModal.settings.conflict_check_enabled" type="checkbox"><span><b>جلوگیری از تداخل</b><small>نوبت هم‌زمان ثبت نشود</small></span></label></div><div class="booking-info-box">هر خدمتی که اینجا تنظیم کنید، در تقویم نوبت‌دهی با همین قوانین نمایش داده می‌شود.</div></div>
          <div v-if="bookingModal.step === 2" class="booking-pane"><div class="booking-pane-title"><div><h4>پزشکان و اپراتورها</h4><p>یک خدمت می‌تواند هم‌زمان به چند پزشک و اپراتور متصل باشد.</p></div><span class="booking-number">۲</span></div><div class="booking-resource-cards"><article v-for="(resource,index) in bookingModal.resources" :key="resource._key || index" class="booking-resource-card"><div class="resource-card-top"><span class="resource-avatar">{{ resource.role === 'doctor' ? 'پ' : 'ا' }}</span><select v-model="resource.role"><option value="doctor">پزشک</option><option value="operator">اپراتور</option></select><button type="button" class="resource-remove" @click="bookingModal.resources.splice(index,1)">حذف</button></div><select v-if="resource.role === 'doctor'" v-model="resource.doctor_id" @change="applyDoctorSchedule(resource)"><option :value="null">انتخاب پزشک</option><option v-for="doctor in doctors" :key="doctor.id" :value="doctor.id">{{ doctor.name }}</option></select><select v-else v-model="resource.staff_id"><option :value="null">انتخاب اپراتور</option><option v-for="person in staff" :key="person.id" :value="person.id">{{ person.name }}</option></select><label class="resource-active"><input v-model="resource.active" type="checkbox"> برای رزرو فعال باشد</label></article><button class="add-resource-card" type="button" @click="addBookingResource">+ افزودن پزشک یا اپراتور</button></div></div>
          <div v-if="bookingModal.step === 3" class="booking-pane">
            <div class="booking-pane-title"><div><h4>روزها و ساعت حضور</h4><p>هر هفت روز نمایش داده می‌شوند؛ فقط روزهای موردنظر را فعال کنید.</p></div><span class="booking-number">۳</span></div>
            <div v-for="(resource,index) in bookingModal.resources" :key="resource._key || index" class="schedule-resource weekly-schedule-resource">
              <div class="schedule-resource-head">
                <div><strong>{{ bookingResourceName(resource) }}</strong><small>{{ activeBookingDayCount(resource).toLocaleString('fa-IR') }} روز فعال</small></div>
                <button v-if="resource.role === 'doctor' && resource.doctor_id" class="text-btn ghost" type="button" @click="applyDoctorSchedule(resource)">اعمال روزهای پزشک</button>
              </div>
              <div class="weekly-schedule-list">
                <div v-for="availability in resource.availabilities" :key="availability.weekday" class="availability-card weekly-day-card" :class="{ active: availability.active }">
                  <label class="weekly-day-toggle"><input v-model="availability.active" type="checkbox"><span></span><b>{{ bookingWeekDayLabel(availability.weekday) }}</b></label>
                  <div class="weekly-day-times"><input v-model="availability.start_time" type="time" :disabled="!availability.active"><span>تا</span><input v-model="availability.end_time" type="time" :disabled="!availability.active"></div>
                  <div v-if="availability.active" class="break-list"><div v-for="(breakItem,bIndex) in (availability.breaks || [])" :key="bIndex" class="break-chip">استراحت <input v-model="breakItem.start_time" type="time"><span>تا</span><input v-model="breakItem.end_time" type="time"><button type="button" @click="availability.breaks.splice(bIndex,1)">×</button></div><button class="break-add" type="button" @click="addBookingBreak(availability)">+ زمان استراحت</button></div>
                  <small v-else class="weekly-day-off">تعطیل / غیرفعال</small>
                </div>
              </div>
            </div>
            <div v-if="!bookingModal.resources.length" class="booking-info-box">ابتدا در مرحله قبل حداقل یک پزشک یا اپراتور اضافه کنید.</div>
          </div>
          <div v-if="bookingModal.step === 4" class="booking-pane booking-online-pane"><div class="booking-pane-title"><div><h4>تنظیمات رزرو آنلاین</h4><p>مشخص کنید کاربران سایت چه زمانی و با چه شرایطی بتوانند رزرو کنند.</p></div><span class="booking-number">۴</span></div><div class="booking-card-grid"><label class="booking-toggle wide"><input v-model="bookingModal.settings.online_enabled" type="checkbox"><span><b>نمایش این خدمت در سایت</b><small>کاربران بتوانند این خدمت را آنلاین ببینند</small></span></label><label class="booking-toggle"><input v-model="bookingModal.settings.online_payment_enabled" type="checkbox"><span><b>پرداخت آنلاین</b><small>پرداخت هنگام رزرو</small></span></label><label class="booking-toggle"><input v-model="bookingModal.settings.online_cancellation_enabled" type="checkbox"><span><b>لغو توسط کاربر</b><small>اجازه لغو رزرو</small></span></label><label class="booking-field-card"><span>رزرو از چند روز بعد</span><small>کاربر از چند روز بعد بتواند رزرو کند</small><input v-model.number="bookingModal.settings.booking_start_after_days" type="number" min="0"></label><label class="booking-field-card"><span>رزرو تا چند روز آینده</span><small>بازه قابل مشاهده در سایت</small><input v-model.number="bookingModal.settings.booking_available_days" type="number" min="1"></label><label v-if="bookingModal.settings.online_enabled" class="booking-field-card"><span>ساعت شروع سایت</span><small>شروع پذیرش رزرو آنلاین</small><input v-model="bookingModal.settings.online_start_time" type="time"></label><label v-if="bookingModal.settings.online_enabled" class="booking-field-card"><span>ساعت پایان سایت</span><small>پایان پذیرش رزرو آنلاین</small><input v-model="bookingModal.settings.online_end_time" type="time"></label></div></div>
          <div class="booking-wizard-footer"><button data-keep-enabled class="text-btn ghost" type="button" @click="closeBookingSettings">انصراف</button><div><button v-if="bookingModal.step > 1" class="text-btn ghost" type="button" @click="bookingModal.step--">مرحله قبل</button><button v-if="bookingModal.step < 4" class="booking-primary-btn" type="button" @click="bookingModal.step++">مرحله بعد</button><button v-else class="booking-primary-btn" type="button" :disabled="bookingModal.saving" @click="saveBookingSettings">{{ bookingModal.saving ? 'در حال ذخیره...' : 'ذخیره تنظیمات' }}</button></div></div>
        </template>
      </section>
    </div>

    <div v-if="tagPicker.row" class="service-tag-popover-backdrop" @mousedown="closeServiceTagPicker">
      <div
        class="service-tag-popover"
        :style="{ top: `${tagPicker.top}px`, left: `${tagPicker.left}px` }"
        @mousedown.stop
      >
        <div class="service-tag-selected">
          <span v-for="(tag, tagIndex) in tagPicker.row.serviceTags" :key="`picked-${tag}`">
            {{ tag }}
            <button v-if="rowGeneralEditable(tagPicker.row)" type="button" :aria-label="`حذف ناحیهٔ ${tag}`" @click="removeServiceTag(tagPicker.row, tagIndex)">×</button>
          </span>
          <small v-if="!tagPicker.row.serviceTags?.length">هنوز ناحیه‌ای انتخاب نشده است.</small>
        </div>
        <template v-if="rowGeneralEditable(tagPicker.row)">
          <input ref="tagSearch" v-model.trim="tagPicker.row.tagDraft" type="search" placeholder="جست‌وجو و افزودن ناحیه" aria-label="جست‌وجوی ناحیه">
          <div class="service-tag-options">
            <button
              v-for="tag in filteredServiceTagOptions(tagPicker.row)"
              :key="`popover-option-${tag}`"
              type="button"
              @click="selectServiceTag(tagPicker.row, tag)"
            >{{ tag }}</button>
            <small v-if="!filteredServiceTagOptions(tagPicker.row).length">ناحیهٔ دیگری پیدا نشد. نواحی را از صفحهٔ «نواحی» ثبت کنید.</small>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>

<script>
import axios from "axios"
import DatePicker from "vue3-persian-datetime-picker"
import Swal from "sweetalert2"
import ServiceTagsManager from "./ServiceTagsManager.vue"
import { applyMoneyInput, formatMoneyInput } from "../utils/moneyInput.js"
import { lockControls } from "../utils/lockControls"
import { moduleOn } from "../utils/tenantModules"

const API = "/api"
const INVENTORY_ZERO_NOTIFICATIONS_KEY = "inventory_zero_stock_notifs_v1"
const SERVICE_SECTION_COLORS_KEY = "service_section_colors_v1"

export default {
  directives: { lockControls },
  props: {
    // از «سرنخ‌ها»: جدول روی همان کالا باز می‌شود.
    initialSearch: { type: String, default: '' },
    permissions: { type: Array, default: () => [] },
  },
  name: "InventoryTable",

  components: {
    DatePicker,
    ServiceTagsManager,
  },

  data() {
    return {
      sections: [],
      savedSectionPayloads: {},
      serviceTagOptions: [],
      rows: [],
      savedItemPayloads: {},
      doctors: [],
      staff: [],
      users: [],
      inventoryView: "table",
      activeRootKey: "",
      activeSubKey: "",
      activeSectionKey: "",
      activeTreeKey: "",
      lowStockOnly: false,
      flashRowId: null,
      expandedSectionKeys: [],
      sectionColors: {},
      colorPickerSectionKey: "",
      floatingHScroll: { show: false, contentWidth: 0, style: {} },
      colorMenuStyle: {},
      customSectionColor: "#2563eb",
      sectionIdRedirects: {},
      selectedRow: null,
      tagPicker: {
        row: null,
        top: 0,
        left: 0,
      },
      defaultAddonsModal: { open: false, row: null, draftIds: [], query: '', globalMode: false, parentLocalId: '' },
      addonDefinitions: [],
      // ماژول «مراقبت‌ها»: ستون انتخاب صفحهٔ مراقبتی هر خدمت فقط وقتی ماژول خریداری شده باشد.
      careModule: { enabled: false, pages: [] },
      addonManager: { open: false, items: [] },
      showDefaultCommissionModal: false,
      commissionDeleting: false,
      defaultCommissionRow: null,
      defaultCommissionDraft: {
        type: "percent",
        value: 0
      },
      commissionPersonKey: "",
      commissionDraft: {
        type: "percent",
        value: 0
      },
      bulkCommission: {
        target: "section",
        sectionKey: "",
        tag: "",
        type: "percent",
        value: 0
      },
      faceProblemsSettings: {
        open: false,
        draft: [],
        draftInput: "",
        saving: false,
        error: "",
      },
      sectionCommissionModal: {
        open: false,
        section: null,
        mode: "inherit",
        value: 0,
      },
      sectionCommissionPersonKey: "",
      sectionCommissionDraft: {
        type: "percent",
        value: 0,
      },
      bulkPriceModal: {
        open: false,
        step: "form",
        section: null,
        method: "percent",
        percentInput: "",
        fixedAmount: 0,
        applyPrice: true,
        applyCost: true,
        saving: false,
        idempotencyKey: "",
        history: [],
        historyLoading: false,
        expandedHistoryId: null,
      },
      stockMovement: {
        open: false,
        row: null,
        direction: "increase",
        quantity: null,
        description: "",
        history: [],
        loading: false,
        saving: false,
      },
      movementList: { row: null, items: [], dateFrom: "", dateTo: "", loading: false },
      clinicSchedule: { active_days: ["saturday", "monday", "wednesday"], interval_minutes: 15, day_times: {} },
      bookingModal: { open: false, row: null, step: 1, loading: false, saving: false, settings: {}, resources: [], exceptions: [], rules: [], scheduleJson: "[]" },
      searchQuery: "",
      isFetching: true,
      isSaving: false,
      hasUnsavedChanges: false,
      saveState: "idle",
      saveTimer: null,
      originalStockByKey: {}
    }
  },

  computed: {
    canBulkIncreasePrice() {
      return this.can("inventory.price.edit") || this.can("inventory.cost.edit")
    },
    bulkPriceSectionKey() {
      return this.bulkPriceModal.section ? this.sectionKey(this.bulkPriceModal.section) : ""
    },
    bulkPriceSectionPath() {
      if (!this.bulkPriceModal.section) return "زیربخش انتخاب‌شده"
      return this.sectionLineage(this.bulkPriceModal.section).map(item => item.name).filter(Boolean).join(" / ")
        || this.bulkPriceModal.section.name
        || "زیربخش انتخاب‌شده"
    },
    bulkPriceDirectRows() {
      const key = this.bulkPriceSectionKey
      if (!key) return []
      return this.rows.filter(row => this.rowSectionKey(row) === key)
    },
    bulkPriceActiveRows() {
      return this.bulkPriceDirectRows.filter(row => row.active !== false)
    },
    bulkPriceInactiveCount() {
      return this.bulkPriceDirectRows.filter(row => row.active === false).length
    },
    bulkPriceParsedPercent() {
      const raw = String(this.bulkPriceModal.percentInput ?? "")
        .replace(/[۰-۹]/g, d => String("۰۱۲۳۴۵۶۷۸۹".indexOf(d)))
        .replace(/[٠-٩]/g, d => String("٠١٢٣٤٥٦٧٨٩".indexOf(d)))
        .replace(/٫/g, ".")
        .replace(/,/g, "")
        .trim()
      if (!raw) return null
      if (!/^\d+(\.\d{1,2})?$/.test(raw)) return NaN
      const num = Number(raw)
      return Number.isFinite(num) ? num : NaN
    },
    bulkPriceNumericValue() {
      if (this.bulkPriceModal.method === "percent") {
        return this.bulkPriceParsedPercent
      }
      const amt = Number(this.bulkPriceModal.fixedAmount)
      return Number.isFinite(amt) && amt > 0 ? Math.trunc(amt) : null
    },
    bulkPriceValueError() {
      if (this.bulkPriceModal.method === "percent") {
        const raw = String(this.bulkPriceModal.percentInput ?? "").trim()
        if (!raw) return ""
        const val = this.bulkPriceParsedPercent
        if (Number.isNaN(val)) return "درصد افزایش را به‌صورت عدد معتبر (حداکثر ۲ رقم اعشار، مثل ۵ یا ۷.۵) وارد کنید."
        if (val <= 0) return "درصد افزایش باید بزرگ‌تر از صفر باشد."
        if (val > 1000) return "درصد افزایش نمی‌تواند بیشتر از ۱۰۰۰ درصد باشد."
        return ""
      }
      const amt = Number(this.bulkPriceModal.fixedAmount)
      if (!amt) return ""
      if (!Number.isInteger(amt) || amt < 1) return "مبلغ ثابت باید یک عدد صحیح و بزرگ‌تر از صفر به تومان باشد."
      if (amt > 1000000000000) return "مبلغ واردشده بیش از حد مجاز است."
      return ""
    },
    bulkPriceFormValid() {
      if (!this.bulkPriceModal.section?.id) return false
      if (!this.bulkPriceActiveRows.length) return false
      if (!this.bulkPriceModal.applyPrice && !this.bulkPriceModal.applyCost) return false
      if (this.bulkPriceValueError) return false
      const val = this.bulkPriceNumericValue
      if (val === null || Number.isNaN(val) || val <= 0) return false
      if (this.bulkPriceModal.method === "percent" && val > 1000) return false
      return true
    },
    bulkPriceSelectedColumnsLabel() {
      const cols = []
      if (this.bulkPriceModal.applyPrice) cols.push("قیمت کالا / خدمت")
      if (this.bulkPriceModal.applyCost) cols.push("هزینه مواد")
      return cols.join(" و ") || "-"
    },
    bulkPriceMethodSummary() {
      const val = this.bulkPriceNumericValue
      if (!val || Number.isNaN(val)) return "-"
      if (this.bulkPriceModal.method === "percent") {
        return `درصدی (+${val.toLocaleString("fa-IR")}٪)`
      }
      return `مبلغ ثابت (+${this.formatNumberWithCommas(val)} تومان)`
    },
    bulkPricePreviewRows() {
      if (!this.bulkPriceFormValid) return []
      const method = this.bulkPriceModal.method
      const val = this.bulkPriceNumericValue
      return this.bulkPriceActiveRows.map(row => {
        const oldAmount = Math.max(0, Math.round(Number(row.amount) || 0))
        const oldPrice = Math.max(0, Math.round(Number(row.price) || 0))
        const newAmount = this.bulkPriceModal.applyPrice
          ? this.computeBulkPricePreview(oldAmount, method, val)
          : oldAmount
        const newPrice = this.bulkPriceModal.applyCost
          ? this.computeBulkPricePreview(oldPrice, method, val)
          : oldPrice
        return {
          id: row.id || row.localId,
          name: row.name,
          oldAmount,
          newAmount,
          oldPrice,
          newPrice,
        }
      })
    },
    inventoryColspan() {
      return 8 + ['price', 'cost', 'stock', 'min_stock', 'item_commission', 'booking'].filter(field => this.fieldView(field)).length - 1;
    },
    sectionColorsList() {
      return ["#1e3a8a", "#2563eb", "#3b82f6", "#60a5fa", "#93c5fd", "#0e7490", "#0891b2", "#06b6d4", "#22d3ee", "#99f6e4", "#047857", "#059669", "#10b981", "#34d399", "#65a30d", "#84cc16", "#a3e635", "#ca8a04", "#d97706", "#f59e0b", "#ea580c", "#f97316", "#be123c", "#dc2626", "#ef4444", "#fb7185", "#db2777", "#ec4899", "#7c3aed", "#8b5cf6", "#a78bfa", "#4338ca", "#475569", "#64748b", "#0f172a"]
    },
    movementIncreaseTotal() {
      return this.movementList.items.reduce((sum, item) => sum + Math.max(0, Number(item.quantity || 0)), 0)
    },
    movementDecreaseTotal() {
      return this.movementList.items.reduce((sum, item) => sum + Math.min(0, Number(item.quantity || 0)), 0)
    },
    activeSectionName() {
      return this.activeSection?.name || this.activeRootSection?.name || "بخش انتخاب‌شده"
    },

    activeRootSection() {
      return this.sections.find(section => this.sectionKey(section) === this.activeRootKey)
    },

    isRootSelection() {
      return Boolean(this.activeRootKey && !this.activeSectionKey && this.activeTreeKey === this.activeRootKey)
    },

    needsCompletedHierarchy() {
      return !this.searchQuery && !this.isSubsection(this.activeSection)
    },

    inventoryEmptyMessage() {
      if (this.lowStockOnly && !this.searchQuery) return "هیچ خدمتی به حداقل موجودی نرسیده است."
      if (this.searchQuery) return "نتیجه‌ای برای این جست‌وجو در خدمات پیدا نشد."
      if (this.needsCompletedHierarchy) return "برای تعریف خدمت باید یک زیر‌بخش انتخاب کنید."
      return "برای این بخش هنوز آیتمی ثبت نشده است."
    },

    rootSections() {
      return this.sections.filter(section => !String(section.parent_id || section.parentId || '').trim())
    },

    activeSubSections() {
      return this.childSections(this.activeRootKey)
    },

    inventoryTreeNodes() {
      const nodes = []
      const walk = (parentKey, level) => {
        this.childSections(parentKey).forEach(section => {
          const children = this.childSections(this.sectionKey(section))
          nodes.push({ section, level, hasChildren: children.length > 0 })
          if (children.length && this.isTreeExpanded(section)) {
            walk(this.sectionKey(section), level + 1)
          }
        })
      }
      walk("", 1)
      return nodes
    },

    expandableSectionKeys() {
      return this.sections
        .filter(section => this.childSections(this.sectionKey(section)).length)
        .map(section => this.sectionKey(section))
    },

    allTreeExpanded() {
      const keys = this.expandableSectionKeys
      return keys.length > 0 && keys.every(key => this.expandedSectionKeys.includes(key))
    },

    activeSection() {
      return this.sections.find(section => this.sectionKey(section) === this.activeSectionKey)
    },

    activeSectionRows() {
      if (!this.activeSectionKey) return []
      return this.rows.filter(row => this.rowSectionKey(row) === this.activeSectionKey)
    },

    // آیتم‌های فعالی که به حداقل موجودی رسیده یا تمام شده‌اند؛ تمام‌شده‌ها اول، بعد بیشترین کمبود.
    lowStockRows() {
      return this.rows
        .filter(row => String(row.name || '').trim() && row.active !== false && this.isLowStockRow(row))
        .sort((a, b) => {
          const zeroA = this.inventoryStockValue(a) <= 0 ? 0 : 1
          const zeroB = this.inventoryStockValue(b) <= 0 ? 0 : 1
          if (zeroA !== zeroB) return zeroA - zeroB
          return (this.inventoryStockValue(a) - this.inventoryMinStockValue(a)) - (this.inventoryStockValue(b) - this.inventoryMinStockValue(b))
        })
    },

    stockMovementPreview() {
      const movement = this.stockMovement
      const current = Number(movement.row?.stock) || 0
      const min = Number(movement.row?.minStock) || 0
      const quantity = Math.max(0, Math.floor(Number(movement.quantity) || 0))
      const next = movement.direction === 'decrease' ? current - quantity : current + quantity
      return { current, min, quantity, next, currentClass: this.stockClass(current, min) }
    },

    lowStockBySection() {
      const counts = {}
      this.lowStockRows.forEach(row => {
        const key = this.rowSectionKey(row)
        counts[key] ??= { count: 0, zero: false }
        counts[key].count += 1
        if (this.inventoryStockValue(row) <= 0) counts[key].zero = true
      })
      return counts
    },

    displayedRows() {
      const query = this.normalizeSearchText(this.searchQuery)
      const baseRows = this.lowStockOnly ? this.lowStockRows : this.rows
      if (!query) return this.lowStockOnly ? this.lowStockRows : this.activeSectionRows

      return baseRows.filter(row => {
        const commissionRecipients = (row.commissions || [])
          .map(commission => commission.recipient_name)
          .join(" ")
        const searchableText = [
          row.name,
          (row.serviceTags || []).join(" "),
          this.sectionNameForRow(row),
          row.amount,
          this.formatNumberWithCommas(row.amount),
          row.price,
          this.formatNumberWithCommas(row.price),
          row.count,
          row.stock,
          row.minStock,
          commissionRecipients
        ].join(" ")

        const normalizedText = this.normalizeSearchText(searchableText)
        return query.split(" ").every(term => normalizedText.includes(term))
      })
    },

    chartData() {
      return this.displayedRows
        .filter(row => row.name !== "" && row.active && row.trackStock)
        .map(row => ({
          ...row,
          chartStock: this.inventoryStockValue(row),
          chartMinStock: this.inventoryMinStockValue(row)
        }))
    },

    activeSectionServiceTags() {
      return Array.from(new Set(this.activeSectionRows
        .flatMap(row => row.serviceTags || [])
        .map(tag => String(tag || '').trim())
        .filter(Boolean)))
        .sort((a, b) => a.localeCompare(b, "fa"))
    },

    allServiceTags() {
      return Array.from(new Set(this.rows
        .flatMap(row => row.serviceTags || [])
        .map(tag => String(tag || '').trim())
        .filter(Boolean)))
        .sort((a, b) => a.localeCompare(b, "fa"))
    },

    bulkCommissionRows() {
      return this.commissionScopeRows
    },

    commissionScopeRows() {
      if (this.bulkCommission.target === "all") return this.rows

      if (this.bulkCommission.target === "group") {
        const groupKey = String(this.bulkCommission.sectionKey || this.activeRootKey || "")
        const descendantSectionKeys = this.descendantSectionKeys(groupKey)
        return this.rows.filter(row => descendantSectionKeys.includes(this.rowSectionKey(row)))
      }

      if (this.bulkCommission.target === "item") {
        return this.selectedRow ? [this.selectedRow] : []
      }

      if (this.bulkCommission.target === "tag") {
        if (!this.bulkCommission.tag) return []
        return this.rows.filter(row => (row.serviceTags || []).includes(this.bulkCommission.tag))
      }

      const sectionKey = this.bulkCommission.sectionKey || this.activeSectionKey
      return this.rows.filter(row => this.rowSectionKey(row) === String(sectionKey))
    },

    bulkCommissionTargetLabel() {
      const count = this.bulkCommissionRows.length
      if (this.bulkCommission.target === "tag") {
        return this.bulkCommission.tag ? `${count} آیتم در ${this.bulkCommission.tag}` : "یک ناحیه را انتخاب کنید"
      }
      return `${count} آیتم در ${this.activeSectionName}`
    },

    commissionScopeSubtitle() {
      if (this.bulkCommission.target === "all") return "پورسانت کلی برای همه خدمات"
      if (this.bulkCommission.target === "group") {
        const group = this.sections.find(item => this.sectionKey(item) === String(this.bulkCommission.sectionKey || this.activeRootKey))
        return `پورسانت کلی همه آیتم‌های گروه ${group?.name || 'انتخاب‌شده'}`
      }
      if (this.bulkCommission.target === "tag") return this.bulkCommission.tag ? `زیر‌بخش ${this.bulkCommission.tag}` : "یک زیر‌بخش را انتخاب کنید"
      if (this.bulkCommission.target === "item") return this.selectedRow ? this.selectedRow.name || "آیتم بدون نام" : "یک آیتم را انتخاب کنید"
      const section = this.sections.find(item => this.sectionKey(item) === String(this.bulkCommission.sectionKey || this.activeSectionKey))
      return `بخش ${section?.name || this.activeSectionName}`
    },

    savedCommissionRows() {
      const defined = this.commissionScopeRows.filter(row => this.commissionDefined(row))
      if (!defined.length) return []
      const target = this.bulkCommission.target
      if (target === "item") {
        return defined.map(row => ({
          key: `item-${row.localId}`,
          title: row.name || "این خدمت",
          detail: "پورسانت این خدمت",
          type: row.defaultCommissionType,
          value: row.defaultCommissionValue,
          rows: [row]
        }))
      }
      const first = defined[0]
      const mixed = defined.some(row => row.defaultCommissionType !== first.defaultCommissionType
        || Number(row.defaultCommissionValue) !== Number(first.defaultCommissionValue))
      const titles = { all: "پورسانت کلی", group: "پورسانت کلی گروه", tag: "پورسانت ناحیه" }
      const global = {
        key: `global-${target}`,
        global: true,
        title: titles[target] || "پورسانت بخش",
        detail: mixed
          ? `${defined.length.toLocaleString("fa-IR")} خدمت با مقدارهای متفاوت`
          : `${defined.length.toLocaleString("fa-IR")} خدمت`,
        type: first.defaultCommissionType,
        value: first.defaultCommissionValue,
        mixed,
        rows: defined
      }
      const services = defined.map(row => ({
        key: `service-${row.id || row.localId}`,
        title: row.name || "خدمت بدون نام",
        detail: this.sectionNameForRow(row),
        type: row.defaultCommissionType,
        value: row.defaultCommissionValue,
        rows: [row]
      }))
      return [global, ...services]
    },

    selectedRowLocalId: {
      get() {
        return this.selectedRow?.localId || ""
      },
      set(localId) {
        const row = this.rows.find(item => item.localId === localId)
        if (row) this.selectRow(row)
      }
    },

    saveStatusText() {
      return {
        idle: this.hasUnsavedChanges ? "تغییرات ذخیره نشده" : "بدون تغییر",
        dirty: "تغییرات ذخیره نشده",
        saving: "در حال ذخیره...",
        saved: "ذخیره شد",
        error: "خطا در ذخیره"
      }[this.saveState] || ""
    }
    ,filteredDefaultAddonOptions() {
      const query = this.normalizeSearchText(this.defaultAddonsModal.query)
      return this.addonDefinitions.filter(item => {
        if (item.active === false) return false
        const text = this.normalizeSearchText(`${item.name} ${item.amount} ${item.stock}`)
        return !query || text.includes(query)
      })
    }
  },

  watch: {
    sections: {
      handler() {
        this.queueSave()
      },
      deep: true
    },

    rows: {
      handler() {
        this.rows.forEach(row => {
          const stock = Number(row.stock)
          const normalizedStock = Number.isFinite(stock) ? Math.trunc(stock) : 0
          if (row.stock !== normalizedStock) row.stock = normalizedStock
        })
        this.queueSave()
      },
      deep: true
    },
  },

  beforeUnmount() {
    window.removeEventListener('scroll', this.onWindowScrollForFloatingHScroll, true)
    window.removeEventListener('resize', this.updateFloatingHScroll)
    this._floatingHScrollObserver?.disconnect()
    if (this._closeColorMenuOnScroll) {
      window.removeEventListener('scroll', this._closeColorMenuOnScroll, true)
      window.removeEventListener('resize', this._closeColorMenuOnScroll)
    }
  },

  updated() {
    this.observeFloatingHScroll()
  },

  mounted() {
    if (this.initialSearch) this.searchQuery = this.initialSearch
    window.addEventListener('scroll', this.onWindowScrollForFloatingHScroll, true)
    window.addEventListener('resize', this.updateFloatingHScroll)
    this.$nextTick(() => this.observeFloatingHScroll())
    try { this.sectionColors = JSON.parse(localStorage.getItem(SERVICE_SECTION_COLORS_KEY) || "{}") || {} } catch { this.sectionColors = {} }
    if (localStorage.getItem('inventory-open-service-tags') === '1') {
      localStorage.removeItem('inventory-open-service-tags')
      this.inventoryView = 'service-tags'
    }
    this.fetchData()
  },

  methods: {
    moduleOn,
    can(permission) {
      return (this.permissions || []).includes(permission);
    },
    // هر فیلد کالا/خدمت سطح «مشاهده» و «مشاهده و ویرایش» مستقل دارد (config/roles.php → مدیریت خدمات و انبار).
    fieldPermissions(field) {
      return field === 'cost' ? ['inventory.cost', 'inventory.cost.edit'] : [`inventory.${field}.view`, `inventory.${field}.edit`];
    },
    fieldView(field) {
      return this.can(this.fieldPermissions(field)[0]);
    },
    fieldEdit(field, row = null) {
      if (!this.can(this.fieldPermissions(field)[1])) return false;
      return row?.id ? true : this.can('inventory.create');
    },
    rowGeneralEditable(row) {
      return row?.id ? this.can('inventory.update') : this.can('inventory.create');
    },
    sanitizeStockInput(event, target, key) {
      const normalized = String(event.target.value ?? '').split(/[.,٫]/, 1)[0].replace(/[^0-9]/g, '')
      target[key] = normalized === '' ? null : Number(normalized)
      event.target.value = normalized
    },
    sectionColor(section) {
      let current = section
      const visited = new Set()
      while (current && !visited.has(String(this.sectionKey(current)))) {
        const key = String(this.sectionKey(current))
        visited.add(key)
        if (this.sectionColors[key]) return this.sectionColors[key]
        const parentKey = String(current.parent_id || current.parentId || "")
        current = parentKey ? this.sections.find(item => String(this.sectionKey(item)) === parentKey) : null
      }
      return "#cbd5e1"
    },
    // پالت رنگ fixed است تا زیر لبهٔ کادرِ اسکرول‌دار «ساختار خدمات» بریده نشود.
    // جدول عوض می‌شود (بخش دیگر، جستجو)؛ ResizeObserver همیشه روی کادر فعلی جدول باشد.
    observeFloatingHScroll() {
      const wrap = this.$refs.inventoryTableWrap
      if (wrap === this._floatingHScrollTarget) return
      this._floatingHScrollObserver?.disconnect()
      this._floatingHScrollTarget = wrap || null
      if (wrap && typeof ResizeObserver !== 'undefined') {
        this._floatingHScrollObserver = new ResizeObserver(() => this.updateFloatingHScroll())
        this._floatingHScrollObserver.observe(wrap)
        const table = wrap.querySelector('table')
        if (table) this._floatingHScrollObserver.observe(table)
      }
      this.updateFloatingHScroll()
    },

    // اسکرول خودِ جدول یا نوار شناور جای جدول را عوض نمی‌کند؛ فقط اسکرول صفحه/والدها مهم است.
    onWindowScrollForFloatingHScroll(event) {
      const target = event?.target
      if (target && (target === this.$refs.inventoryTableWrap || target === this.$refs.inventoryFloatingHScroll)) return
      this.updateFloatingHScroll()
    },

    updateFloatingHScroll() {
      const wrap = this.$refs.inventoryTableWrap
      if (!wrap || !wrap.isConnected) {
        if (this.floatingHScroll.show) this.floatingHScroll = { show: false, contentWidth: 0, style: {} }
        return
      }
      const rect = wrap.getBoundingClientRect()
      const viewportBottom = window.innerHeight
      const overflowing = wrap.scrollWidth > wrap.clientWidth + 1
      // نوار خودِ جدول دیده نمی‌شود، ولی بخشی از جدول روی صفحه است.
      const show = overflowing && rect.bottom > viewportBottom && rect.top < viewportBottom - 60
      const style = { left: `${Math.round(rect.left + wrap.clientLeft)}px`, width: `${wrap.clientWidth}px` }
      const next = { show, contentWidth: wrap.scrollWidth, style }
      const appearing = show && !this.floatingHScroll.show
      if (JSON.stringify(next) !== JSON.stringify(this.floatingHScroll)) this.floatingHScroll = next
      if (appearing) this.$nextTick(() => this.alignFloatingHScrollOnAppear())
    },

    alignFloatingHScrollOnAppear() {
      const wrap = this.$refs.inventoryTableWrap
      const bar = this.$refs.inventoryFloatingHScroll
      if (wrap && bar && Math.abs(bar.scrollLeft - wrap.scrollLeft) >= 1) bar.scrollLeft = wrap.scrollLeft
    },

    syncFloatingHScrollFromTable() {
      const wrap = this.$refs.inventoryTableWrap
      const bar = this.$refs.inventoryFloatingHScroll
      // مقایسهٔ مقدار جلوی رفت‌وبرگشت بی‌پایان دو اسکرول را می‌گیرد.
      if (!wrap || !bar || Math.abs(bar.scrollLeft - wrap.scrollLeft) < 1) return
      bar.scrollLeft = wrap.scrollLeft
    },

    syncTableFromFloatingHScroll() {
      const wrap = this.$refs.inventoryTableWrap
      const bar = this.$refs.inventoryFloatingHScroll
      if (!wrap || !bar || Math.abs(bar.scrollLeft - wrap.scrollLeft) < 1) return
      wrap.scrollLeft = bar.scrollLeft
    },

    toggleSectionColorMenu(key, event) {
      const next = this.colorPickerSectionKey === String(key) ? "" : String(key)
      this.colorPickerSectionKey = next
      if (!next) return
      const rect = event?.currentTarget?.getBoundingClientRect?.()
      if (!rect) { this.colorMenuStyle = {}; return }
      const width = 190, height = 330, gap = 6, margin = 8
      const left = Math.min(Math.max(margin, rect.left - 4), window.innerWidth - width - margin)
      const below = rect.bottom + gap
      const top = below + height > window.innerHeight - margin ? Math.max(margin, rect.top - gap - height) : below
      this.colorMenuStyle = { position: 'fixed', top: `${top}px`, left: `${left}px`, right: 'auto', zIndex: 3000 }
      // ارتفاع واقعی پالت بعد از رسم؛ وقتی بالای دکمه باز می‌شود دقیقاً به دکمه بچسبد.
      this.$nextTick(() => {
        const menu = this.$el?.querySelector?.('.tree-color-menu')
        const actual = menu?.getBoundingClientRect?.().height
        if (!actual || this.colorPickerSectionKey !== next) return
        const fitsBelow = below + actual <= window.innerHeight - margin
        const finalTop = fitsBelow ? below : Math.max(margin, rect.top - gap - actual)
        this.colorMenuStyle = { ...this.colorMenuStyle, top: `${finalTop}px` }
      })
      if (!this._closeColorMenuOnScroll) {
        this._closeColorMenuOnScroll = () => { this.colorPickerSectionKey = "" }
        window.addEventListener('scroll', this._closeColorMenuOnScroll, true)
        window.addEventListener('resize', this._closeColorMenuOnScroll)
      }
    },
    setSectionColorFor(key, color) {
      if (!key) return
      const section = this.sections.find(item => String(this.sectionKey(item)) === String(key))
      if (section) section.color = color || null
      if (color) this.sectionColors = { ...this.sectionColors, [String(key)]: color }
      else { const next = { ...this.sectionColors }; delete next[String(key)]; this.sectionColors = next }
      localStorage.setItem(SERVICE_SECTION_COLORS_KEY, JSON.stringify(this.sectionColors))
      this.colorPickerSectionKey = ""
      this.queueSave()
    },
    async openBookingSettings(row) {
      const rowName = row?.name
      if (!row?.id) {
        await this.saveData(false)
        if (this.hasUnsavedChanges) return
        row = this.rows.find(item => item.name === rowName)
      }
      if (!row?.id) return
      this.bookingModal = { open: true, row, step: 1, loading: true, saving: false, bookingVersion: 0, settings: {}, resources: [], exceptions: [], rules: [], scheduleJson: "[]" }
      try {
        const { data } = await axios.get(`${API}/inventory/${row.id}/booking-settings`)
        const payload = data.data || data
        this.bookingModal.bookingVersion = Number(payload.booking_version || 0)
        this.bookingModal.settings = { ...(payload.settings || {}) }
        this.bookingModal.resources = (payload.resources || []).map((item, index) => ({
          ...item,
          _key: `booking-resource-${item.id || index}`,
          availabilities: this.completeBookingWeek(item.availabilities || [])
        }))
        this.bookingModal.exceptions = payload.exceptions || []
        this.bookingModal.rules = payload.rules || []
        this.bookingModal.scheduleJson = JSON.stringify(this.bookingModal.resources.flatMap((resource, resourceIndex) => (resource.availabilities || []).map(availability => ({ resource_index: resourceIndex, weekday: availability.weekday, start_time: availability.start_time, end_time: availability.end_time, slot_interval_minutes: availability.slot_interval_minutes, breaks: availability.breaks || [] }))), null, 2)
      } catch (error) {
        Swal.fire({ icon: "error", title: "خطا", text: error?.response?.data?.message || "تنظیمات وقت‌دهی دریافت نشد." })
        this.bookingModal.open = false
      } finally {
        this.bookingModal.loading = false
      }
    },
    closeBookingSettings() {
      if (!this.bookingModal.saving) this.bookingModal.open = false
    },
    async confirmDisableBooking() {
      const result = await Swal.fire({
        icon: "warning",
        title: "وقت‌دهی غیرفعال شود؟",
        text: "اطلاعات پزشکان، اپراتورها و ساعت‌های حضور پاک نمی‌شود و فقط امکان وقت‌دهی این خدمت غیرفعال خواهد شد.",
        showCancelButton: true,
        confirmButtonText: "بله، غیرفعال شود",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true,
      })
      if (!result.isConfirmed) return
      this.bookingModal.settings.booking_enabled = false
      this.bookingModal.step = 1
      await this.saveBookingSettings()
    },
    defaultBookingAvailabilities(resource = null) {
      const schedule = this.clinicSchedule || {}
      const dayMap = { saturday: 0, sunday: 1, monday: 2, tuesday: 3, wednesday: 4, thursday: 5, friday: 6 }
      const doctor = resource?.role === "doctor" ? this.doctors.find(item => Number(item.id) === Number(resource.doctor_id)) : null
      const doctorDays = Array.isArray(doctor?.available_days) ? doctor.available_days : []
      const normalizedDoctorDays = doctorDays.map(day => String(day).trim().toLowerCase()).map(day => ({ "شنبه": "saturday", "یکشنبه": "sunday", "دوشنبه": "monday", "سه شنبه": "tuesday", "سه‌شنبه": "tuesday", "چهارشنبه": "wednesday", "پنجشنبه": "thursday", "جمعه": "friday" }[day] || day).replace(" ", ""))
      const activeDays = normalizedDoctorDays.length ? normalizedDoctorDays.filter(day => dayMap[day] !== undefined) : (Array.isArray(schedule.active_days) && schedule.active_days.length ? schedule.active_days : Object.keys(dayMap))
      return Object.entries(dayMap).map(([day, weekday]) => {
        const times = schedule.day_times?.[day] || { start: "09:00", end: "17:00" }
        return { weekday, start_time: String(times.start || "09:00").slice(0, 5), end_time: String(times.end || "17:00").slice(0, 5), slot_interval_minutes: schedule.interval_minutes || null, active: activeDays.includes(day), breaks: [] }
      })
    },
    completeBookingWeek(availabilities = []) {
      const existing = new Map((availabilities || []).map(item => [Number(item.weekday), item]))
      const defaults = this.defaultBookingAvailabilities()
      return defaults.map(day => {
        const saved = existing.get(Number(day.weekday))
        return saved
          ? { ...day, ...saved, weekday: Number(day.weekday), active: saved.active !== false, breaks: Array.isArray(saved.breaks) ? saved.breaks : [] }
          : { ...day, active: false }
      })
    },
    bookingWeekDayLabel(weekday) {
      return ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'][Number(weekday)] || 'روز'
    },
    bookingResourceName(resource) {
      if (resource?.role === 'doctor') return this.doctors.find(item => Number(item.id) === Number(resource.doctor_id))?.name || resource?.name || 'پزشک انتخاب‌شده'
      return this.staff.find(item => Number(item.id) === Number(resource?.staff_id))?.name || resource?.name || 'اپراتور انتخاب‌شده'
    },
    activeBookingDayCount(resource) {
      return (resource?.availabilities || []).filter(item => item.active !== false).length
    },
    addBookingResource() {
      const resource = { role: "doctor", doctor_id: null, staff_id: null, active: true, sort_order: this.bookingModal.resources.length, availabilities: this.completeBookingWeek([]), _key: `new-${Date.now()}` }
      this.bookingModal.resources.push(resource)
    },
    applyDoctorSchedule(resource) {
      if (resource?.role !== "doctor" || !resource.doctor_id) return
      resource.availabilities = this.defaultBookingAvailabilities(resource)
    },
    addBookingBreak(availability) {
      availability.breaks ||= []
      availability.breaks.push({ title: "استراحت", start_time: "14:00", end_time: "15:00", active: true })
    },
    async saveBookingSettings() {
      const modal = this.bookingModal
      if (!modal.row?.id || modal.saving) return
      let schedule = []
      try {
        schedule = modal.scheduleJson ? JSON.parse(modal.scheduleJson) : []
        if (!Array.isArray(schedule)) throw new Error("array")
      } catch (error) {
        Swal.fire({ icon: "warning", title: "برنامه نامعتبر است", text: "JSON برنامه حضور و استراحت را اصلاح کنید." })
        return
      }
      const resources = modal.resources.map(resource => ({ ...resource, availabilities: resource.availabilities || [] }))
      // برنامه دیداری مرحله سوم منبع اصلی است؛ JSON فقط برای داده‌های قدیمی/سازگاری نگه داشته شده است.
      if (schedule.length && resources.length && resources.every(resource => !(resource.availabilities || []).length)) {
        schedule.forEach(item => {
          const target = resources[Number(item.resource_index || 0)]
          if (target) (target.availabilities ||= []).push({ weekday: item.weekday, start_time: item.start_time, end_time: item.end_time, slot_interval_minutes: item.slot_interval_minutes || null, breaks: item.breaks || [] })
        })
      }
      modal.saving = true
      try {
        const { data } = await axios.put(`${API}/inventory/${modal.row.id}/booking-settings`, { booking_version: modal.bookingVersion, settings: modal.settings, resources, exceptions: modal.exceptions, rules: modal.rules })
        const payload = data.data || data
        modal.bookingVersion = Number(payload.booking_version || 0)
        modal.resources = payload.resources || resources
        modal.open = false
        await this.fetchData({ keepState: true })
        Swal.fire({ icon: "success", toast: true, position: "top-end", timer: 2200, showConfirmButton: false, title: "تنظیمات وقت‌دهی ذخیره شد" })
      } catch (error) {
        const status = Number(error?.response?.status || 0)
        const serverMessage = String(error?.response?.data?.message || '')
        const validationErrors = error?.response?.data?.errors || {}
        const isSafeMessage = serverMessage && !/SQLSTATE|Integrity constraint|Duplicate entry|insert into|select .* from|Connection:/i.test(serverMessage)
        const invalidField = Object.keys(validationErrors)[0] || ''
        const validationMessage = invalidField.startsWith('resources')
          ? 'در مرحله «منابع وقت‌دهی»، پزشک یا اپراتور و ساعت‌های حضور را بررسی کنید.'
          : invalidField.includes('online_')
            ? 'در مرحله «رزرو آنلاین»، ساعت شروع و پایان را بررسی کنید.'
            : invalidField.includes('slot_interval')
              ? 'فاصله بین نوبت‌ها را در تنظیمات پایه بررسی کنید.'
              : 'اطلاعات تنظیمات را بررسی و دوباره ذخیره کنید.'
        const message = status === 422
          ? (Object.keys(validationErrors).length ? validationMessage : (isSafeMessage ? serverMessage : validationMessage))
          : status === 409
            ? isSafeMessage ? serverMessage : 'تنظیمات این خدمت هم‌زمان تغییر کرده است. تنظیمات را دوباره بارگذاری و پس از بررسی ذخیره کنید.'
            : !error?.response
              ? 'ارتباط با سرور برقرار نشد. اتصال اینترنت را بررسی کنید و سپس وضعیت ذخیره را دوباره ببینید.'
              : 'تنظیمات ذخیره نشد. چند لحظه بعد دوباره تلاش کنید؛ اگر مشکل ادامه داشت، به مدیر سیستم اطلاع دهید.'
        const result = await Swal.fire({
          icon: 'error',
          title: 'ذخیره تنظیمات انجام نشد',
          text: message,
          showCancelButton: status === 409,
          confirmButtonText: status === 409 ? 'بارگذاری دوباره تنظیمات' : 'متوجه شدم',
          cancelButtonText: 'فعلاً بماند'
        })
        if (status === 409 && result.isConfirmed) await this.openBookingSettings(modal.row)
      } finally {
        modal.saving = false
      }
    },
    async openStockMovement(row) {
      if (!row?.id) {
        const rowName = row?.name
        await this.saveData(false)
        if (this.hasUnsavedChanges) return
        row = this.rows.find(item => item.name === rowName)
        if (!row?.id) return
      }
      this.stockMovement = { open: true, row, direction: "increase", quantity: null, description: "", history: [], loading: true, saving: false }
      try {
        const { data } = await axios.get(`${API}/inventory/${row.id}/movements`)
        this.stockMovement.history = data.movements || []
        this.syncServerStock(row, data.item)
      } finally {
        this.stockMovement.loading = false
      }
    },
    stepStockMovement(delta) {
      const next = (Math.floor(Number(this.stockMovement.quantity) || 0)) + delta
      this.stockMovement.quantity = next < 1 ? null : next
    },
    closeStockMovement() {
      if (!this.stockMovement.saving) this.stockMovement.open = false
    },
    async openMovementList(row) {
      this.closeStockMovement()
      this.movementList = { row, items: [], dateFrom: "", dateTo: "", loading: false }
      this.inventoryView = 'movements'
      await this.loadMovementList()
    },
    closeMovementList() {
      if (this.movementList.loading) return
      this.movementList = { row: null, items: [], dateFrom: "", dateTo: "", loading: false }
      this.inventoryView = 'table'
    },
    openServiceTagsPage() {
      this.closeServiceTagPicker()
      this.inventoryView = 'service-tags'
    },
    closeServiceTagsPage() {
      this.inventoryView = 'table'
    },
    syncServiceTagOptions(tags) {
      this.serviceTagOptions = (tags || []).map(tag => String(tag?.name || '').trim()).filter(Boolean)
    },
    raiseMovementDatePicker(pickerVm = null) {
      requestAnimationFrame(() => {
        const picker = pickerVm?.$refs?.picker
          || document.querySelector('body > .vpd-wrapper:last-of-type')
          || document.querySelector('.movement-date-picker-popover')
        if (!picker) return
        picker.style.setProperty('z-index', '2147483006', 'important')
        const container = picker.querySelector?.('.vpd-container')
        if (container) container.style.setProperty('z-index', '2147483007', 'important')
      })
    },
    async loadMovementList() {
      if (!this.movementList.row?.id) return
      this.movementList.loading = true
      try {
        const { data } = await axios.get(`${API}/inventory/${this.movementList.row.id}/movements`, { params: { date_from: this.movementList.dateFrom || undefined, date_to: this.movementList.dateTo || undefined, limit: 500 } })
        this.movementList.items = data.movements || []
        this.syncServerStock(this.movementList.row, data.item)
      } finally {
        this.movementList.loading = false
      }
    },
    async saveStockMovement() {
      const movement = this.stockMovement
      const quantity = Number(movement.quantity)
      if (!movement.row?.id || movement.saving) return
      if (!Number.isInteger(quantity) || quantity < 1) {
        Swal.fire({ icon: "warning", title: "تعداد نامعتبر است", text: "موجودی کالا فقط باید یک عدد صحیحِ بزرگ‌تر از صفر باشد." })
        return
      }
      movement.saving = true
      try {
        const { data } = await axios.post(`${API}/inventory/adjust-stock`, {
          inventory_id: movement.row.id,
          direction: movement.direction,
          quantity,
          description: movement.description,
        })
        this.syncServerStock(movement.row, data.item)
        movement.history = [data.movement, ...movement.history]
        movement.quantity = null
        movement.description = ""
        window.dispatchEvent(new CustomEvent("app:notifications-changed"))
      } catch (error) {
        Swal.fire({ icon: "error", title: "ثبت گردش انجام نشد", text: error.response?.data?.message || "موجودی قابل تغییر نیست." })
      } finally {
        movement.saving = false
      }
    },
    formatMovementDate(value) {
      if (!value) return '-'
      return new Intl.DateTimeFormat('fa-IR-u-ca-persian', {
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit'
      }).format(new Date(value))
    },
    syncServerStock(row, item) {
      if (!row?.id || !item) return
      const saved = JSON.parse(this.savedItemPayloads[String(row.id)] || '{}')
      row.stock = Math.trunc(Number(item.stock) || 0)
      saved.stock = row.stock
      if (row.content_save_version === item.content_save_version) {
        row.save_version = item.save_version
        row.updated_at = item.updated_at
        saved.save_version = item.save_version
        saved.updated_at = item.updated_at
      }
      this.savedItemPayloads[String(row.id)] = JSON.stringify(saved)
      const key = this.inventoryNotificationKey(row)
      if (key) this.originalStockByKey[key] = row.stock
      this.$nextTick(() => {
        const sectionsChanged = this.sections.some(section => !section.id ||
          this.savedSectionPayloads[String(section.id)] !== JSON.stringify(this.sectionPayload(section)))
          || Object.keys(this.savedSectionPayloads).some(id => !this.sections.some(section => String(section.id) === id))
        const itemsChanged = this.rows.some(current => !current.id ||
          this.savedItemPayloads[String(current.id)] !== JSON.stringify(this.itemPayload(current)))
          || Object.keys(this.savedItemPayloads).some(id => !this.rows.some(current => String(current.id) === id))
        this.hasUnsavedChanges = sectionsChanged || itemsChanged
        if (!this.hasUnsavedChanges) this.saveState = 'idle'
      })
    },
    async fetchData(options = {}) {
      const previousSectionKey = this.activeSectionKey
      const previousSelectedName = this.selectedRow?.name || ""
      this.isFetching = true
      let loaded = false

      try {
        const fresh = Date.now()
        const [inventoryRes, contextRes, settingsRes] = await Promise.all([
          axios.get(`${API}/inventory`, { params: { _fresh: fresh }, headers: { "Cache-Control": "no-cache" } }),
          axios.get(`${API}/inventory/context`, { params: { _fresh: fresh }, headers: { "Cache-Control": "no-cache" } }),
          axios.get(`${API}/settings`, { params: { _fresh: fresh }, headers: { "Cache-Control": "no-cache" } }).catch(() => ({ data: {} }))
        ])

        if (settingsRes.data?.clinic_schedule) this.clinicSchedule = { ...this.clinicSchedule, ...settingsRes.data.clinic_schedule }

        this.doctors = contextRes.data.doctors || []
        this.staff = contextRes.data.staff || []
        this.users = contextRes.data.users || []
        this.serviceTagOptions = Array.isArray(contextRes.data.service_tags)
          ? contextRes.data.service_tags
          : []
        this.addonDefinitions = Array.isArray(contextRes.data.addons) ? contextRes.data.addons : []
        const care = contextRes.data.care || {}
        this.careModule = { enabled: Boolean(care.enabled), pages: Array.isArray(care.pages) ? care.pages : [] }

        const normalizedSections = this.normalizeInventorySections(contextRes.data.sections || [])
        this.sectionIdRedirects = normalizedSections.redirects

        this.sections = normalizedSections.sections.map((section, index) => ({
          id: section.id,
          client_id: null,
          updated_at: section.updated_at,
          save_version: section.save_version,
          parent_id: section.parent_id || section.parentId || null,
          level: Number(section.level || 1),
            name: section.name,
          color: section.color || null,
          photos_required: section.photos_required !== false && section.photosRequired !== false,
          commission_type: ['percent', 'fixed'].includes(section.commission_type || section.commissionType)
            ? (section.commission_type || section.commissionType)
            : null,
          commission_value: ['percent', 'fixed'].includes(section.commission_type || section.commissionType)
            ? (Number(section.commission_value ?? section.commissionValue) || 0)
            : null,
          commissions: (section.commissions || []).map(commission => this.mapCommission(commission)),
          sort_order: section.sort_order ?? index
        }))
        const databaseColors = this.sections.reduce((colors, section) => {
          if (section.color) colors[String(this.sectionKey(section))] = section.color
          return colors
        }, {})
        this.sectionColors = { ...this.sectionColors, ...databaseColors }

        if (!this.sections.length) {
          this.sections = this.defaultSections()
        }

        this.expandedSectionKeys = this.sections
          .filter(section => Number(section.level || 1) < 2)
          .map(section => this.sectionKey(section))

        const requestedSectionKey = this.consumeRequestedSectionKey()
        const restoredSection = this.sections.find(section => this.sectionKey(section) === previousSectionKey)
        const requestedSection = requestedSectionKey
          ? this.selectableSectionForKey(requestedSectionKey)
          : null

        if (requestedSection) {
          this.selectHierarchyForLeaf(requestedSection)
          this.inventoryView = "table"
        } else if (options.keepState && restoredSection) {
          this.selectHierarchyForLeaf(restoredSection)
        } else {
          this.selectFirstLeaf()
        }

        this.rows = (inventoryRes.data || []).map((item, index) => this.normalizeItem(item, index))
        this.originalStockByKey = this.makeStockSnapshot(this.rows)

        if (this.rows.length && !contextRes.data.sections?.length) {
          this.rows.forEach(row => {
            row.section_id = this.activeSectionKey
          })
        }

        this.savedSectionPayloads = Object.fromEntries(this.sections
          .filter(section => section.id)
          .map(section => [String(section.id), JSON.stringify(this.sectionPayload(section))]))
        this.savedItemPayloads = Object.fromEntries(this.rows
          .filter(row => row.id)
          .map(row => [String(row.id), JSON.stringify(this.itemPayload(row))]))

        this.selectedRow = options.keepState
          ? this.activeSectionRows.find(row => row.name === previousSelectedName) || this.activeSectionRows[0] || null
          : this.activeSectionRows[0] || null
        loaded = true
      } catch (error) {
        console.error(error)
      } finally {
        await this.$nextTick()
        this.isFetching = false
        if (options.keepState && loaded) {
          this.hasUnsavedChanges = false
          this.saveState = "saved"
        }
      }
      return loaded
    },

    consumeRequestedSectionKey() {
      const requestedId = localStorage.getItem("inventory-open-section-id")
      if (!requestedId) return ""
      localStorage.removeItem("inventory-open-section-id")
      return this.resolveSectionKey(requestedId)
    },

    selectableSectionForKey(sectionKey) {
      const section = this.sections.find(item => this.sectionKey(item) === String(sectionKey || ""))
      if (!section) return null
      return this.firstLeafInBranch(section)
    },

    normalizeInventorySections(sections = []) {
      return {
        sections: (sections || []).map(section => ({
          ...section,
          level: Math.max(1, Number(section.level || 1)),
          parent_id: section.parent_id || section.parentId || null,
        })),
        redirects: {},
      }
    },

    resolveSectionKey(sectionKey) {
      const key = String(sectionKey || "")
      return this.sectionIdRedirects[key] || key
    },

    firstSelectableSectionKey() {
      const section = this.sections.find(item => !this.childSections(this.sectionKey(item)).length) || this.sections[0]
      return section ? this.sectionKey(section) : ""
    },

    normalizeItem(item, index) {
      const fallbackSection = this.firstSelectableSectionKey()
      const rawSectionKey = item.section_id || item.section?.id || fallbackSection

      return {
        localId: `row-${item.id || Date.now()}-${index}`,
        id: item.id || null,
        updated_at: item.updated_at,
        save_version: item.save_version,
        content_save_version: item.content_save_version,
        section_id: this.resolveSectionKey(rawSectionKey) || fallbackSection,
        name: item.name || "",
        serviceTags: Array.isArray(item.service_tags || item.serviceTags) ? [...(item.service_tags || item.serviceTags)] : [],
        defaultAddonIds: (item.default_addons || item.defaultAddons || []).map(addon => String(addon.id || addon)).filter(Boolean),
        addonDefinitionIds: (item.addon_definitions || item.addonDefinitions || []).map(addon => String(addon.id || addon)).filter(Boolean),
        tagDraft: "",
        tagPickerOpen: false,
        amount: Number(item.amount) || 0,
        price: Number(item.price) || 0,
        count: Number(item.count) || 0,
        stock: Math.trunc(Number(item.stock) || 0),
        trackStock: Boolean(item.track_stock),
        minStock: Number(item.min_stock ?? item.minStock ?? 5),
        active: item.active === undefined ? true : Boolean(item.active),
        showQuantity: item.show_quantity !== false && item.showQuantity !== false,
        followupDays: Math.max(0, Number(item.followup_days ?? item.followupDays ?? 0) || 0),
        carePageId: item.care_page_id ? String(item.care_page_id) : '',
        sort_order: item.sort_order ?? index,
        defaultCommissionType: item.default_commission_type || "percent",
        defaultCommissionValue: Number(item.default_commission_value) || 0,
        bookingSetting: item.booking_setting || item.bookingSetting || null,
        bookingResources: item.booking_resources || item.bookingResources || [],
        commissions: (item.commissions || []).map(commission => this.mapCommission(commission))
      }
    },

    queueSave() {
      if (this.isFetching) return
      clearTimeout(this.saveTimer)
      this.hasUnsavedChanges = true
      this.saveState = "dirty"
    },

    inventoryNotificationKey(row) {
      if (row?.id) return `id:${row.id}`
      const name = String(row?.name || "").trim()
      return name ? `name:${name}` : ""
    },

    makeStockSnapshot(rows) {
      return (rows || []).reduce((snapshot, row) => {
        const key = this.inventoryNotificationKey(row)
        if (key) snapshot[key] = Number(row.stock) || 0
        return snapshot
      }, {})
    },

    readInventoryZeroNotifications() {
      try {
        const value = JSON.parse(localStorage.getItem(INVENTORY_ZERO_NOTIFICATIONS_KEY) || "[]")
        return Array.isArray(value) ? value : []
      } catch {
        return []
      }
    },

    sectionPayload(section) {
      const hasRule = ['percent', 'fixed'].includes(section.commission_type)
      return {
        id: section.id,
        updated_at: section.updated_at,
        save_version: section.save_version,
        client_id: section.client_id,
        parent_id: section.parent_id,
        level: section.level,
        name: section.name,
        color: section.color || this.sectionColors[String(this.sectionKey(section))] || null,
        photos_required: section.photos_required !== false,
        commission_type: hasRule ? section.commission_type : null,
        commission_value: hasRule ? (Number(section.commission_value) || 0) : null,
        commissions: (section.commissions || []).map(commission => this.mapCommission(commission)),
        sort_order: section.sort_order
      }
    },

    itemPayload(row) {
      return {
        id: row.id,
        updated_at: row.updated_at,
        save_version: row.save_version,
        content_save_version: row.content_save_version,
        client_id: row.localId,
        section_id: row.section_id,
        name: row.name,
        service_tags: this.normalizedServiceTags(row.serviceTags),
        default_addon_ids: row.defaultAddonIds,
        addon_definition_ids: row.addonDefinitionIds,
        amount: row.amount,
        price: row.price,
        count: row.count,
        stock: row.stock,
        track_stock: row.trackStock,
        min_stock: row.minStock,
        active: row.active,
        show_quantity: row.showQuantity !== false,
        followup_days: row.followupDays,
        ...(this.careModule.enabled ? { care_page_id: row.carePageId ? Number(row.carePageId) : null } : {}),
        sort_order: row.sort_order,
        default_commission_type: row.defaultCommissionType,
        default_commission_value: row.defaultCommissionValue,
        commissions: row.commissions
      }
    },

    carePageTitle(id) {
      return id ? (this.careModule.pages.find(page => String(page.id) === String(id))?.title || '') : ''
    },

    changedItemPayload(item) {
      if (!item.id) return item
      const previous = JSON.parse(this.savedItemPayloads[String(item.id)] || '{}')
      const changed = Object.fromEntries(Object.entries(item).filter(([key, value]) =>
        !['id', 'updated_at', 'save_version', 'content_save_version', 'client_id'].includes(key)
        && JSON.stringify(value) !== JSON.stringify(previous[key])))
      return {
        id: item.id,
        save_version: item.save_version,
        content_save_version: item.content_save_version,
        ...changed
      }
    },

    writeInventoryZeroNotifications(notifications) {
      localStorage.setItem(INVENTORY_ZERO_NOTIFICATIONS_KEY, JSON.stringify(notifications))
      window.dispatchEvent(new CustomEvent("app:notifications-changed"))
    },

    registerZeroStockNotifications() {
      const currentSnapshot = this.makeStockSnapshot(this.rows)
      const existing = this.readInventoryZeroNotifications()
      const existingEventKeys = new Set(existing.map(item => item.eventKey).filter(Boolean))
      const createdAt = new Date().toISOString()
      const nextNotifications = [...existing]

      this.rows.forEach((row) => {
        const key = this.inventoryNotificationKey(row)
        if (!key) return

        const previousStock = Number(this.originalStockByKey[key] ?? 0)
        const currentStock = Number(row.stock) || 0
        if (previousStock <= 0 || currentStock > 0) return

        const eventKey = `${key}:${createdAt.slice(0, 19)}`
        if (existingEventKeys.has(eventKey)) return

        nextNotifications.push({
          id: eventKey,
          eventKey,
          inventoryKey: key,
          itemId: row.id || null,
          itemName: row.name || "محصول بدون نام",
          createdAt
        })
      })

      if (nextNotifications.length !== existing.length) {
        this.writeInventoryZeroNotifications(nextNotifications)
      } else {
        // شمارش هشدار موجودی در منو باید بلافاصله بعد از ذخیره به‌روز شود.
        window.dispatchEvent(new CustomEvent("app:notifications-changed"))
      }

      this.originalStockByKey = currentSnapshot
    },

    async saveData(showFeedback = false) {
      if (this.isSaving || this.isFetching) return
      // فقط ردیف‌هایی که همین حالا ذخیره می‌شوند (جدید یا تغییرکرده) بررسی می‌شوند؛ خدمت قدیمی‌ای که
      // در بخش اصلی مانده نباید جلوی ذخیرهٔ تغییر خدمت‌های دیگر (مثل دورهٔ پیگیری) را بگیرد.
      const invalidRows = this.rows.filter(row => {
        const payload = this.itemPayload(row)
        if (payload.id && this.savedItemPayloads[String(payload.id)] === JSON.stringify(payload)) return false
        const section = this.sections.find(item => this.sectionKey(item) === this.rowSectionKey(row))
        return !this.isSubsection(section)
      })
      if (invalidRows.length) {
        const names = invalidRows.map(row => row.name || "خدمت بدون نام").slice(0, 5).join("، ")
        await Swal.fire({
          icon: "warning",
          title: "انتخاب زیر‌بخش الزامی است",
          text: `خدمت را نمی‌توان در بخش اصلی تعریف کرد؛ برای این خدمت‌ها یک زیر‌بخش انتخاب یا ایجاد کنید: ${names}`
        })
        return
      }
      clearTimeout(this.saveTimer)
      this.isSaving = true
      this.saveState = "saving"

      try {
        const sectionPayloads = this.sections.map(section => this.sectionPayload(section))
        const itemPayloads = this.rows.map(row => this.itemPayload(row))
        const currentSectionIds = new Set(this.sections.filter(section => section.id).map(section => String(section.id)))
        const currentItemIds = new Set(this.rows.filter(row => row.id).map(row => String(row.id)))
        const { data } = await axios.post(`${API}/inventory`, {
          sections: sectionPayloads.filter(section => !section.id ||
            this.savedSectionPayloads[String(section.id)] !== JSON.stringify(section)),
          items: itemPayloads.filter(item => !item.id ||
            this.savedItemPayloads[String(item.id)] !== JSON.stringify(item))
            .map(item => this.changedItemPayload(item)),
          deleted_section_ids: Object.keys(this.savedSectionPayloads).filter(id => !currentSectionIds.has(id)).map(Number),
          deleted_item_ids: Object.keys(this.savedItemPayloads).filter(id => !currentItemIds.has(id)).map(Number)
        })
        this.sections.forEach(section => {
          if (!section.id && section.client_id && data.section_ids?.[section.client_id]) {
            section.id = data.section_ids[section.client_id]
          }
          if (section.parent_id && data.section_ids?.[section.parent_id]) {
            section.parent_id = data.section_ids[section.parent_id]
          }
        })
        this.rows.forEach(row => {
          if (!row.id && data.item_ids?.[row.localId]) row.id = data.item_ids[row.localId]
          if (row.section_id && data.section_ids?.[row.section_id]) row.section_id = data.section_ids[row.section_id]
        })
        this.registerZeroStockNotifications()
        this.hasUnsavedChanges = false
        this.saveState = "saved"

        if (!await this.fetchData({ keepState: true })) {
          this.hasUnsavedChanges = true
          this.saveState = "error"
          Swal.fire({ icon: "warning", title: "ذخیره انجام شد", text: "اطلاعات ذخیره شد، اما بارگذاری دوباره ممکن نبود. اتصال را بررسی و صفحه را تازه‌سازی کنید." })
        }

        setTimeout(() => {
          if (!this.hasUnsavedChanges && this.saveState === "saved") {
            this.saveState = "idle"
          }
        }, 1800)
      } catch (error) {
        console.error(error)
        this.hasUnsavedChanges = true
        this.saveState = "error"
        const serverMessage = String(error?.response?.data?.message || '')
        const message = /SQLSTATE|Foreign key|Connection:|delete from|insert into/i.test(serverMessage)
          ? 'ذخیره خدمات انجام نشد. دوباره تلاش کنید؛ اگر مشکل تکرار شد به مدیر سیستم اطلاع دهید.'
          : serverMessage || 'اطلاعات خدمات ذخیره نشد. اتصال را بررسی کنید و دوباره تلاش کنید.'
        Swal.fire({ icon: "error", title: "خطا در ذخیره", text: message })
      } finally {
        this.isSaving = false
      }
    },

    defaultSections() {
      const root = this.makeSection("پوست و زیبایی", null, 1)
      const sub = this.makeSection("ژل", root.client_id, 2)
      return [root, sub]
    },

    makeSection(name = "", parentId = null, level = 1) {
      return {
        id: null,
        client_id: `section-${Date.now()}-${Math.random().toString(16).slice(2)}`,
        parent_id: parentId,
        level,
        name,
        photos_required: true,
        commission_type: null,
        commission_value: null,
        commissions: [],
        sort_order: this.sections.length
      }
    },

    sectionPhotosRequired(section) {
      return section?.photos_required !== false
    },

    toggleSectionPhotosRequired(section) {
      if (!section) return
      section.photos_required = section.photos_required === false
    },

    rowShowQuantity(row) {
      return row?.showQuantity !== false
    },

    toggleRowShowQuantity(row) {
      if (!row) return
      row.showQuantity = row.showQuantity === false
    },

    sectionHasGeneralCommissionRule(section) {
      return ['percent', 'fixed'].includes(section?.commission_type)
    },

    sectionHasPersonalCommissions(section) {
      return Array.isArray(section?.commissions) && section.commissions.length > 0
    },

    sectionHasCommissionRule(section) {
      return this.sectionHasGeneralCommissionRule(section) || this.sectionHasPersonalCommissions(section)
    },

    sectionCommissionTooltip(section) {
      const parts = []
      if (this.sectionHasGeneralCommissionRule(section)) {
        const number = Number(section.commission_value) || 0
        parts.push(section.commission_type === 'fixed'
          ? `عمومی: ${number.toLocaleString('fa-IR')} تومان ثابت`
          : `عمومی: ${number.toLocaleString('fa-IR')}٪`)
      }
      if (this.sectionHasPersonalCommissions(section)) {
        parts.push(`اختصاصی: ${section.commissions.length.toLocaleString('fa-IR')} نفر`)
      }
      return parts.length ? parts.join(' · ') : 'بدون قانون پورسانت'
    },

    sectionCommissionModalTitle(section) {
      const name = String(section?.name || '').trim() || 'بدون نام'
      return Number(section?.level || 1) <= 1
        ? `تنظیم پورسانت بخش ${name}`
        : `تنظیم پورسانت زیربخش ${name}`
    },

    openSectionCommissionModal(section) {
      if (!section) return
      if (!Array.isArray(section.commissions)) section.commissions = []
      const hasRule = this.sectionHasGeneralCommissionRule(section)
      this.sectionCommissionPersonKey = ""
      this.sectionCommissionDraft = { type: "percent", value: 0 }
      this.sectionCommissionModal = {
        open: true,
        section,
        mode: hasRule ? section.commission_type : 'inherit',
        value: hasRule ? (Number(section.commission_value) || 0) : 0,
      }
    },

    closeSectionCommissionModal() {
      this.sectionCommissionPersonKey = ""
      this.sectionCommissionDraft = { type: "percent", value: 0 }
      this.sectionCommissionModal = { open: false, section: null, mode: 'inherit', value: 0 }
    },

    applySectionCommissionRule(section, mode, value) {
      if (!section) return
      if (mode === 'percent' || mode === 'fixed') {
        section.commission_type = mode
        section.commission_value = Number(value) || 0
      } else {
        section.commission_type = null
        section.commission_value = null
      }
    },

    addSectionCommission() {
      const section = this.sectionCommissionModal.section
      if (!section || !this.sectionCommissionPersonKey) return
      if (!Array.isArray(section.commissions)) section.commissions = []

      const [type, id] = this.sectionCommissionPersonKey.split(":")
      const recipient = this.findRecipient(type, Number(id))
      if (!recipient) return

      const existing = section.commissions.find(
        item => item.recipient_type === type && Number(item.recipient_id) === Number(id)
      )
      const payload = {
        recipient_type: type,
        recipient_id: Number(id),
        recipient_name: recipient.name,
        commission_type: this.sectionCommissionDraft.type,
        commission_value: Number(this.sectionCommissionDraft.value) || 0
      }
      if (existing) Object.assign(existing, payload)
      else section.commissions.push(payload)

      this.sectionCommissionPersonKey = ""
      this.sectionCommissionDraft = { type: "percent", value: 0 }
      this.queueSave()
    },

    async removeSectionCommission(commission) {
      const section = this.sectionCommissionModal.section
      if (!section || !commission) return
      const confirmed = await Swal.fire({
        icon: "warning",
        title: "حذف پورسانت اختصاصی",
        text: `پورسانت ${commission.recipient_name || "این شخص"} از این بخش حذف شود؟`,
        showCancelButton: true,
        confirmButtonText: "حذف",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true
      })
      if (!confirmed.isConfirmed) return
      if (!commission.id) {
        section.commissions = (section.commissions || []).filter(item => item !== commission)
        this.queueSave()
        return
      }
      await this.requestCommissionDeletion({ commission_id: commission.id })
    },

    saveSectionCommissionModal() {
      const section = this.sectionCommissionModal.section
      if (!section) return
      this.applySectionCommissionRule(section, this.sectionCommissionModal.mode, this.sectionCommissionModal.value)
      this.queueSave()
      this.closeSectionCommissionModal()
    },

    clearSectionCommissionRule() {
      const section = this.sectionCommissionModal.section
      if (!section) return
      this.applySectionCommissionRule(section, 'inherit', 0)
      this.sectionCommissionModal.mode = 'inherit'
      this.sectionCommissionModal.value = 0
      this.queueSave()
    },

    computeBulkPricePreview(current, method, value) {
      const base = Math.max(0, Math.round(Number(current) || 0))
      if (method === "fixed") {
        return base + Math.round(Number(value) || 0)
      }
      if (base <= 0) return 0
      const basisPoints = Math.round(Number(value) * 100)
      return Math.floor((base * (10000 + basisPoints) + 5000) / 10000)
    },

    generateBulkPriceIdempotencyKey() {
      if (typeof crypto !== "undefined" && typeof crypto.randomUUID === "function") {
        return crypto.randomUUID()
      }
      return `bp-${Date.now()}-${Math.random().toString(16).slice(2)}`
    },

    async openBulkPriceModal(section) {
      if (!section || !this.isSubsection(section)) return
      if (!this.canBulkIncreasePrice) return

      let targetSection = section
      if (!targetSection.id) {
        await Swal.fire({
          icon: "warning",
          title: "ابتدا تغییرات را ذخیره کنید",
          text: "این زیربخش هنوز ذخیره نشده است. ابتدا روی «ذخیره تغییرات» بزنید و سپس افزایش گروهی قیمت را انجام دهید.",
        })
        return
      }

      if (this.hasUnsavedChanges) {
        const result = await Swal.fire({
          icon: "question",
          title: "ذخیره تغییرات قبلی",
          text: "تغییرات ذخیره‌نشده دارید. پیش از افزایش گروهی قیمت، ابتدا تغییرات فعلی ذخیره شود؟",
          showCancelButton: true,
          confirmButtonText: "ذخیره و ادامه",
          cancelButtonText: "انصراف",
          reverseButtons: true,
        })
        if (!result.isConfirmed) return
        const targetId = targetSection.id
        await this.saveData(false)
        if (this.hasUnsavedChanges) return
        targetSection = this.sections.find(item => Number(item.id) === Number(targetId))
        if (!targetSection) return
      }

      this.bulkPriceModal = {
        open: true,
        step: "form",
        section: targetSection,
        method: "percent",
        percentInput: "",
        fixedAmount: 0,
        applyPrice: this.can("inventory.price.edit"),
        applyCost: this.can("inventory.cost.edit"),
        saving: false,
        idempotencyKey: this.generateBulkPriceIdempotencyKey(),
        history: [],
        historyLoading: true,
        expandedHistoryId: null,
      }
      await this.loadBulkPriceHistory(targetSection.id)
    },

    closeBulkPriceModal() {
      if (this.bulkPriceModal.saving) return
      this.bulkPriceModal.open = false
    },

    onBulkPriceMethodChange() {
      this.bulkPriceModal.idempotencyKey = this.generateBulkPriceIdempotencyKey()
    },

    onBulkPercentInput(event) {
      const normalized = String(event.target.value ?? "")
        .replace(/[۰-۹]/g, d => String("۰۱۲۳۴۵۶۷۸۹".indexOf(d)))
        .replace(/[٠-٩]/g, d => String("٠١٢٣٤٥٦٧٨٩".indexOf(d)))
        .replace(/٫/g, ".")
        .replace(/[^0-9.]/g, "")
      this.bulkPriceModal.percentInput = normalized
      event.target.value = normalized
    },

    onBulkFixedAmountInput(event) {
      this.bulkPriceModal.fixedAmount = applyMoneyInput(event.target)
    },

    proceedBulkPriceConfirm() {
      if (!this.bulkPriceFormValid) return
      this.bulkPriceModal.idempotencyKey = this.generateBulkPriceIdempotencyKey()
      this.bulkPriceModal.step = "confirm"
    },

    async loadBulkPriceHistory(sectionId) {
      if (!sectionId) return
      this.bulkPriceModal.historyLoading = true
      try {
        const { data } = await axios.get(`${API}/inventory/sections/${sectionId}/bulk-price-increases`)
        this.bulkPriceModal.history = Array.isArray(data?.history) ? data.history : []
      } catch {
        this.bulkPriceModal.history = []
      } finally {
        this.bulkPriceModal.historyLoading = false
      }
    },

    async confirmBulkPriceIncrease() {
      const modal = this.bulkPriceModal
      if (modal.saving || !this.bulkPriceFormValid || !modal.section?.id) return

      modal.saving = true
      try {
        const sectionId = modal.section.id
        const { data } = await axios.post(`${API}/inventory/sections/${sectionId}/bulk-price-increase`, {
          method: modal.method,
          value: this.bulkPriceNumericValue,
          apply_price: Boolean(modal.applyPrice),
          apply_cost: Boolean(modal.applyCost),
          idempotency_key: modal.idempotencyKey,
        })

        // Switch view to the updated subsection and reload from server so table matches DB 100%.
        const targetSection = this.sections.find(item => Number(item.id) === Number(sectionId))
        if (targetSection) {
          this.selectHierarchyForLeaf(targetSection)
        }
        modal.open = false
        await this.fetchData({ keepState: true })

        const count = Number(data?.summary?.updated_count || 0).toLocaleString("fa-IR")
        const auditId = data?.audit_id ? ` (کد سابقه: #${data.audit_id})` : ""
        Swal.fire({
          icon: "success",
          toast: true,
          position: "top-end",
          timer: 3500,
          showConfirmButton: false,
          title: `افزایش قیمت برای ${count} خدمت اعمال شد${auditId}`,
        })
      } catch (error) {
        const errors = error?.response?.data?.errors || {}
        const first = Object.values(errors).flat()[0]
        const rawMessage = String(first || error?.response?.data?.message || "")
        const message = /SQLSTATE|Connection:/i.test(rawMessage)
          ? "اعمال افزایش گروهی قیمت انجام نشد. دوباره تلاش کنید."
          : (rawMessage || "اعمال افزایش گروهی قیمت انجام نشد. اتصال را بررسی کنید.")
        await Swal.fire({
          icon: "error",
          title: "افزایش گروهی اعمال نشد",
          text: message,
        })
      } finally {
        modal.saving = false
      }
    },

    normalizeFaceProblem(value) {
      return String(value || '').trim().replace(/[يى]/g, 'ی').replace(/ك/g, 'ک').replace(/\s+/g, ' ')
    },

    async openFaceProblemsSettings() {
      this.faceProblemsSettings.error = ''
      this.faceProblemsSettings.draftInput = ''
      this.faceProblemsSettings.open = true
      try {
        const { data } = await axios.get('/api/beauty/context')
        this.faceProblemsSettings.draft = Array.isArray(data?.problems) ? [...data.problems] : []
      } catch (error) {
        this.faceProblemsSettings.draft = []
        this.faceProblemsSettings.error = error?.response?.data?.message || error.message || 'دریافت مشکلات چهره انجام نشد.'
      }
    },

    closeFaceProblemsSettings() {
      if (this.faceProblemsSettings.saving) return
      this.faceProblemsSettings.open = false
      this.faceProblemsSettings.draftInput = ''
      this.faceProblemsSettings.error = ''
    },

    addFaceProblem() {
      const problem = this.normalizeFaceProblem(this.faceProblemsSettings.draftInput)
      if (!problem) return
      if (this.faceProblemsSettings.draft.some(item => this.normalizeFaceProblem(item) === problem)) {
        this.faceProblemsSettings.error = 'این مشکل قبلاً اضافه شده است.'
        return
      }
      this.faceProblemsSettings.draft.push(problem)
      this.faceProblemsSettings.draftInput = ''
      this.faceProblemsSettings.error = ''
    },

    removeFaceProblem(index) {
      this.faceProblemsSettings.draft.splice(index, 1)
      this.faceProblemsSettings.error = ''
    },

    async saveFaceProblems() {
      this.faceProblemsSettings.saving = true
      this.faceProblemsSettings.error = ''
      try {
        const { data } = await axios.post('/api/beauty/problems', {
          problems: this.faceProblemsSettings.draft,
        })
        this.faceProblemsSettings.draft = Array.isArray(data?.problems) ? [...data.problems] : []
        this.faceProblemsSettings.open = false
      } catch (error) {
        this.faceProblemsSettings.error = error?.response?.data?.message || error.message || 'ذخیره مشکلات چهره انجام نشد.'
      } finally {
        this.faceProblemsSettings.saving = false
      }
    },

    addRootSection() {
      const section = this.makeSection("خدمات جدید", null, 1)
      this.sections.push(section)
      this.expandedSectionKeys.push(this.sectionKey(section))
      this.selectRoot(section)
    },

    addChildSection(parentKey, level) {
      if (!parentKey) return
      const section = this.makeSection("زیرشاخه جدید", parentKey, level)
      this.sections.push(section)
      if (!this.expandedSectionKeys.includes(String(parentKey))) {
        this.expandedSectionKeys.push(String(parentKey))
      }
      this.selectSub(section)
    },

    selectRoot(section) {
      this.closeServiceTagPicker()
      this.activeRootKey = this.sectionKey(section)
      this.activeTreeKey = this.activeRootKey
      if (!this.expandedSectionKeys.includes(this.activeRootKey)) this.expandedSectionKeys.push(this.activeRootKey)
      this.activeSubKey = ""
      this.activeSectionKey = ""
      this.selectedRow = null
    },

    selectSub(section) {
      this.closeServiceTagPicker()
      this.activeSubKey = this.sectionKey(section)
      this.activeTreeKey = this.activeSubKey
      if (!this.expandedSectionKeys.includes(this.activeSubKey)) this.expandedSectionKeys.push(this.activeSubKey)
      this.activeSectionKey = this.activeSubKey
      this.selectedRow = this.activeSectionRows[0] || null
    },

    selectTreeNode(section) {
      if (!this.isSubsection(section) || this.childSections(this.sectionKey(section)).length) {
        this.selectRoot(section)
        return
      }
      this.selectSub(section)
    },

    isSubsection(section) {
      return Boolean(section && String(section.parent_id || section.parentId || '').trim())
    },

    selectFirstLeaf() {
      const leaf = this.sections
        .filter(section => this.isSubsection(section) && !this.childSections(this.sectionKey(section)).length)
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0))[0]
      if (leaf) {
        this.selectHierarchyForLeaf(leaf)
        return
      }
      const root = this.rootSections[0]
      if (root) this.selectRoot(root)
    },

    selectHierarchyForLeaf(leaf) {
      if (!this.isSubsection(leaf)) {
        this.selectRoot(leaf)
        return
      }
      const lineage = this.sectionLineage(leaf)
      const root = lineage[0]
      this.activeRootKey = root ? this.sectionKey(root) : ""
      this.activeSubKey = this.sectionKey(leaf)
      this.activeSectionKey = this.sectionKey(leaf)
      this.activeTreeKey = this.activeSectionKey
      lineage.map(section => this.sectionKey(section)).filter(Boolean).forEach(key => {
        if (!this.expandedSectionKeys.includes(key)) this.expandedSectionKeys.push(key)
      })
    },

    childSections(parentKey) {
      return this.sections
        .filter(section => String(section.parent_id || "") === String(parentKey || ""))
        .sort((a, b) => Number(a.sort_order || 0) - Number(b.sort_order || 0))
    },

    firstLeafInBranch(section) {
      let current = section
      const visited = new Set()
      while (current && !visited.has(this.sectionKey(current))) {
        visited.add(this.sectionKey(current))
        const child = this.childSections(this.sectionKey(current))[0]
        if (!child) return this.isSubsection(current) ? current : null
        current = child
      }
      return section
    },

    sectionLineage(section) {
      const lineage = []
      let current = section
      const visited = new Set()
      while (current && !visited.has(this.sectionKey(current))) {
        lineage.unshift(current)
        visited.add(this.sectionKey(current))
        current = this.sections.find(item => this.sectionKey(item) === String(current.parent_id || current.parentId || ''))
      }
      return lineage
    },

    descendantSectionKeys(sectionKey) {
      const result = []
      const walk = key => this.childSections(key).forEach(section => {
        const childKey = this.sectionKey(section)
        result.push(childKey)
        walk(childKey)
      })
      walk(String(sectionKey || ''))
      return result
    },

    isTreeExpanded(section) {
      return this.expandedSectionKeys.includes(this.sectionKey(section))
    },

    toggleTreeNode(section) {
      const key = this.sectionKey(section)
      const index = this.expandedSectionKeys.indexOf(key)
      if (index >= 0) this.expandedSectionKeys.splice(index, 1)
      else this.expandedSectionKeys.push(key)
    },

    toggleAllTreeNodes() {
      this.expandedSectionKeys = this.allTreeExpanded ? [] : [...this.expandableSectionKeys]
    },

    isLowStockRow(row) {
      return row.trackStock && ["stock-low", "stock-zero"].includes(this.stockClass(this.inventoryStockValue(row), this.inventoryMinStockValue(row)))
    },

    // تعداد کم‌موجودی‌های یک بخش با همهٔ زیرشاخه‌هایش، برای عدد کنار درخت.
    treeLowStock(section) {
      const key = this.sectionKey(section)
      return [key, ...this.descendantSectionKeys(key)].reduce((total, sectionKey) => {
        const entry = this.lowStockBySection[sectionKey]
        if (!entry) return total
        return { count: total.count + entry.count, zero: total.zero || entry.zero }
      }, { count: 0, zero: false })
    },

    goToLowStockRow(row) {
      const section = this.sections.find(item => this.sectionKey(item) === this.rowSectionKey(row))
      this.lowStockOnly = false
      this.searchQuery = ""
      if (section) this.selectHierarchyForLeaf(section)
      this.selectRow(row)
      this.flashRowId = row.localId
      this.$nextTick(() => {
        this.$el?.querySelector?.(`[data-row-id="${row.localId}"]`)?.scrollIntoView({ block: "center", behavior: "smooth" })
      })
      clearTimeout(this.flashTimer)
      this.flashTimer = setTimeout(() => { this.flashRowId = null }, 2400)
    },

    treeNodeCount(section) {
      return this.childSections(this.sectionKey(section)).length
        ? this.childSections(this.sectionKey(section)).length
        : this.sectionItemCount(section)
    },

    treePlaceholder(level) {
      if (Number(level) === 1) return "مثلا پوست و زیبایی"
      return "مثلا ژل، بوتاکس یا زیرگروه جدید"
    },

    removeSectionNode(section) {
      this.selectTreeNode(section)
      const key = this.sectionKey(section)
      if (this.childSections(key).length) {
        alert("این شاخه زیرشاخه دارد. ابتدا زیرشاخه‌های داخل آن را حذف کنید.")
        return
      }
      if (!this.childSections(key).length && this.rows.some(row => this.rowSectionKey(row) === key)) {
        alert(`این گروه دارای ${this.sectionItemCount(section)} آیتم است. ابتدا آیتم‌های داخل آن را حذف کنید.`)
        return
      }
      if (this.sections.length <= 1) {
        alert("حداقل یک بخش باید در خدمات باقی بماند.")
        return
      }
      const index = this.sections.findIndex(item => this.sectionKey(item) === key)
      if (index >= 0) this.sections.splice(index, 1)
      this.expandedSectionKeys = this.expandedSectionKeys.filter(item => item !== key)
      this.selectFirstLeaf()
    },

    removeActiveSection() {
      if (!this.activeSection) return
      if (Number(this.activeSection.level || 1) !== 2) {
        alert("برای حذف، ابتدا یک زیرشاخه انتخاب کنید.")
        return
      }

      if (this.activeSectionRows.length > 0) {
        alert(`این گروه دارای ${this.activeSectionRows.length} آیتم است. ابتدا همه آیتم‌های این گروه را حذف کنید تا امکان حذف فراهم شود.`)
        return
      }

      if (this.sections.length <= 1) {
        alert("حداقل یک بخش باید در خدمات باقی بماند.")
        return
      }

      const index = this.sections.findIndex(section => this.sectionKey(section) === this.activeSectionKey)
      this.sections.splice(index, 1)
      this.selectFirstLeaf()
    },

    addRow() {
      if (!this.isSubsection(this.activeSection)) {
        alert("ثبت خدمت در بخش اصلی امکان‌پذیر نیست؛ ابتدا یک زیر‌بخش انتخاب یا ایجاد کنید.")
        return
      }
      const row = {
        localId: `row-${Date.now()}-${Math.random().toString(16).slice(2)}`,
        id: null,
        section_id: this.activeSectionKey,
        name: "",
        serviceTags: [],
        defaultAddonIds: [],
        addonDefinitionIds: [],
        tagDraft: "",
        tagPickerOpen: false,
        amount: 0,
        price: 0,
        count: 0,
        stock: 0,
        trackStock: false,
        minStock: 5,
        active: true,
        showQuantity: true,
        followupDays: 0,
        carePageId: '',
        sort_order: this.rows.length,
        defaultCommissionType: "percent",
        defaultCommissionValue: 0,
        commissions: []
      }

      this.rows.push(row)
      this.selectRow(row)
    },

    removeRow(row) {
      this.closeServiceTagPicker()
      const index = this.rows.findIndex(item => item.localId === row.localId)
      if (index === -1) return
      this.rows.splice(index, 1)
      if (this.selectedRow?.localId === row.localId) {
        this.selectedRow = this.activeSectionRows[0] || null
      }
    },

    async duplicateRow(sourceRow) {
      let row = sourceRow
      if (!row?.id || this.hasUnsavedChanges) {
        const sourceName = String(row?.name || '').trim()
        await this.saveData(false)
        if (this.hasUnsavedChanges) return
        row = this.rows.find(item => item.name === sourceName)
      }
      if (!row?.id) return

      const result = await Swal.fire({
        title: 'کپی کامل خدمت',
        text: `تنظیمات «${row.name || 'خدمت'}» کپی می‌شود و موجودی کالای جدید از صفر شروع می‌شود.`,
        input: 'text',
        inputLabel: 'نام خدمت جدید',
        inputPlaceholder: 'نام دلخواه را وارد کنید',
        inputValue: row.name ? `${row.name} - کپی` : '',
        showCancelButton: true,
        confirmButtonText: 'ایجاد نسخه کپی',
        cancelButtonText: 'انصراف',
        reverseButtons: true,
        inputValidator: value => String(value || '').trim() ? undefined : 'نام خدمت جدید را وارد کنید.'
      })
      if (!result.isConfirmed) return

      const newName = String(result.value || '').trim()
      try {
        await axios.post(`${API}/inventory/${row.id}/duplicate`, { name: newName })
        await this.fetchData({ keepState: true })
        const copiedRow = this.rows.find(item => item.name === newName)
        if (copiedRow) this.selectRow(copiedRow)
        await Swal.fire({ icon: 'success', toast: true, position: 'top-end', timer: 2200, showConfirmButton: false, title: 'خدمت با تمام تنظیمات کپی شد' })
      } catch (error) {
        const validationMessage = error?.response?.data?.errors?.name?.[0]
        await Swal.fire({ icon: 'error', title: 'کپی انجام نشد', text: validationMessage || error?.response?.data?.message || 'دوباره تلاش کنید.' })
      }
    },

    selectRow(row) {
      if (this.selectedRow?.localId !== row.localId) this.closeServiceTagPicker()
      this.selectedRow = row
      this.commissionPersonKey = ""
      this.commissionDraft = { type: "percent", value: 0 }
    },

    normalizedServiceTags(tags) {
      const allowed = new Set((this.serviceTagOptions || []).map(tag => this.normalizeTagText(tag)))
      return Array.from(new Set((tags || [])
        .map(tag => String(tag || '').trim())
        .filter(Boolean)
        .filter(tag => !allowed.size || allowed.has(this.normalizeTagText(tag)))))
    },

    normalizeTagText(value) {
      return String(value || '')
        .trim()
        .replace(/[يى]/g, 'ی')
        .replace(/ك/g, 'ک')
        .replace(/\s+/g, ' ')
    },

    filteredServiceTagOptions(row) {
      const selected = new Set((row.serviceTags || []).map(tag => this.normalizeTagText(tag)))
      const query = this.normalizeTagText(row.tagDraft)
      return (this.serviceTagOptions || [])
        .filter(tag => !selected.has(this.normalizeTagText(tag)))
        .filter(tag => !query || this.normalizeTagText(tag).includes(query))
        .slice(0, 80)
    },

    openServiceTagPicker(row, event) {
      const rect = event.currentTarget.getBoundingClientRect()
      const width = Math.min(320, window.innerWidth - 24)
      const viewportPadding = 12
      const left = Math.max(viewportPadding, Math.min(rect.left, window.innerWidth - width - viewportPadding))
      const below = rect.bottom + 8
      const height = Math.min(380, window.innerHeight * 0.6)
      const top = below + height > window.innerHeight
        ? Math.max(viewportPadding, rect.top - height - 8)
        : below

      this.tagPicker = { row, top, left }
      this.$nextTick(() => this.$refs.tagSearch?.focus())
    },

    selectServiceTag(row, tag) {
      row.serviceTags = this.normalizedServiceTags([...(row.serviceTags || []), tag])
      row.tagDraft = "" // پنجره باز می‌ماند تا چند ناحیه پشت سر هم انتخاب شود
      this.queueSave()
      this.$nextTick(() => this.$refs.tagSearch?.focus())
    },

    closeServiceTagPicker() {
      if (this.tagPicker.row) this.tagPicker.row.tagDraft = ""
      this.tagPicker = { row: null, top: 0, left: 0 }
    },

    removeServiceTag(row, tagIndex) {
      row.serviceTags.splice(tagIndex, 1)
      this.queueSave()
    },

    defaultAddonKey(item) {
      return String(item?.id || item?.localId || '')
    },

    openDefaultAddonsModal(row) {
      this.closeServiceTagPicker()
      this.defaultAddonsModal = { open: true, row, draftIds: [...(row.addonDefinitionIds || [])].map(String), query: '', globalMode: false, parentLocalId: row.localId }
    },

    openGlobalDefaultAddonsModal() {
      const row = this.selectedRow || this.activeSectionRows.find(item => item.name) || this.rows.find(item => item.name)
      if (!row) {
        Swal.fire({ icon: 'info', title: 'ابتدا یک کالا ثبت کنید', text: 'بعد از ثبت کالا یا خدمت می‌توانید جانبی‌های پیش‌فرض آن را مدیریت کنید.' })
        return
      }
      this.closeServiceTagPicker()
      this.defaultAddonsModal = { open: true, row, draftIds: [...(row.defaultAddonIds || [])].map(String), query: '', globalMode: true, parentLocalId: row.localId }
    },

    openAddonManager() {
      this.addonManager = { open: true, items: this.addonDefinitions.map(item => ({ ...item, _key: `addon-${item.id}` })) }
    },

    closeAddonManager() { this.addonManager.open = false },

    addAddonDefinition() {
      this.addonManager.items.push({ _key: `addon-${Date.now()}-${Math.random()}`, name: '', amount: 0, price: 0, charge_patient: false, stock: 0, track_stock: false, min_stock: 5, active: true })
    },

    addonDefinitionPayload(item) {
      return {
        id: item.id || null,
        updated_at: item.updated_at,
        save_version: item.save_version,
        name: String(item.name || '').trim(),
        amount: item.amount,
        price: item.price,
        charge_patient: Boolean(item.charge_patient),
        stock: item.stock,
        track_stock: Boolean(item.track_stock),
        min_stock: item.min_stock,
        active: item.active,
        sort_order: item.sort_order
      }
    },

    async saveAddonManager() {
      try {
        const saved = Object.fromEntries(this.addonDefinitions.map(item =>
          [String(item.id), JSON.stringify(this.addonDefinitionPayload(item))]))
        const current = this.addonManager.items.filter(item => String(item.name || '').trim())
        const currentIds = new Set(current.filter(item => item.id).map(item => String(item.id)))
        const { data } = await axios.post(`${API}/inventory/addons`, {
          items: current.map(item => this.addonDefinitionPayload(item))
            .filter(item => !item.id || saved[String(item.id)] !== JSON.stringify(item)),
          deleted_ids: Object.keys(saved).filter(id => !currentIds.has(id)).map(Number)
        })
        this.addonDefinitions = data.addons || this.addonDefinitions
        this.closeAddonManager()
      } catch (error) {
        const message = String(error?.response?.data?.message || '')
        Swal.fire({ icon: 'error', title: 'جانبی‌ها ذخیره نشدند', text: /SQLSTATE|Connection:/i.test(message)
          ? 'دوباره تلاش کنید؛ اگر مشکل تکرار شد به مدیر سیستم اطلاع دهید.'
          : message || 'اتصال را بررسی کنید و دوباره تلاش کنید.' })
      }
    },

    changeDefaultAddonsParent() {
      const row = this.rows.find(item => item.localId === this.defaultAddonsModal.parentLocalId)
      if (!row) return
      this.defaultAddonsModal.row = row
      this.defaultAddonsModal.draftIds = [...(row.defaultAddonIds || [])].map(String)
      this.defaultAddonsModal.query = ''
    },

    closeDefaultAddonsModal() {
      this.defaultAddonsModal = { open: false, row: null, draftIds: [], query: '', globalMode: false, parentLocalId: '' }
    },

    isDefaultAddonSelected(item) {
      return this.defaultAddonsModal.draftIds.includes(this.defaultAddonKey(item))
    },

    toggleDefaultAddon(item) {
      const id = this.defaultAddonKey(item)
      const selected = new Set(this.defaultAddonsModal.draftIds)
      if (selected.has(id)) selected.delete(id)
      else selected.add(id)
      this.defaultAddonsModal.draftIds = [...selected]
    },

    saveDefaultAddonsModal() {
      if (!this.defaultAddonsModal.row) return
      this.defaultAddonsModal.row.addonDefinitionIds = [...this.defaultAddonsModal.draftIds]
      this.closeDefaultAddonsModal()
      this.queueSave()
    },

    openCommissionModal(row = null, target = "section") {
      if (row) this.selectRow(row)
      const nextTarget = target || (row ? "item" : "section")
      this.bulkCommission.target = nextTarget
      this.bulkCommission.sectionKey = nextTarget === "group" ? this.activeRootKey : this.activeSectionKey
      if (nextTarget !== "tag") this.bulkCommission.tag = ""
      this.defaultCommissionRow = row || (nextTarget === "group" ? this.commissionScopeRows[0] : this.selectedRow)
      this.defaultCommissionDraft = {
        type: this.defaultCommissionRow?.defaultCommissionType || this.bulkCommission.type || "percent",
        value: Number(this.defaultCommissionRow?.defaultCommissionValue ?? this.bulkCommission.value) || 0
      }
      this.showDefaultCommissionModal = true
    },

    openDefaultCommissionModal(row) {
      this.openCommissionModal(row, "item")
    },

    closeDefaultCommissionModal() {
      this.showDefaultCommissionModal = false
      this.defaultCommissionRow = null
    },

    saveDefaultCommissionModal() {
      const rows = this.commissionScopeRows
      if (!rows.length) return
      rows.forEach(row => {
        row.defaultCommissionType = this.defaultCommissionDraft.type
        row.defaultCommissionValue = Number(this.defaultCommissionDraft.value) || 0
      })
      this.bulkCommission.type = this.defaultCommissionDraft.type
      this.bulkCommission.value = Number(this.defaultCommissionDraft.value) || 0
      this.queueSave()
      this.closeDefaultCommissionModal()
    },

    applyBulkCommission() {
      const rows = this.bulkCommissionRows
      if (!rows.length) return

      rows.forEach(row => {
        row.defaultCommissionType = this.bulkCommission.type
        row.defaultCommissionValue = Number(this.bulkCommission.value) || 0
      })
      this.queueSave()
    },

    addCommission() {
      if (!this.selectedRow || !this.commissionPersonKey) return

      const [type, id] = this.commissionPersonKey.split(":")
      const recipient = this.findRecipient(type, Number(id))
      if (!recipient) return

      const existing = this.selectedRow.commissions.find(
        item => item.recipient_type === type && Number(item.recipient_id) === Number(id)
      )

      const payload = {
        recipient_type: type,
        recipient_id: Number(id),
        recipient_name: recipient.name,
        commission_type: this.commissionDraft.type,
        commission_value: Number(this.commissionDraft.value) || 0
      }

      if (existing) {
        Object.assign(existing, payload)
      } else {
        this.selectedRow.commissions.push(payload)
      }

      this.commissionPersonKey = ""
      this.commissionDraft = { type: "percent", value: 0 }
    },

    async removeCommission(commission) {
      if (!this.selectedRow || !commission) return
      const confirmed = await Swal.fire({
        icon: "warning",
        title: "حذف پورسانت اختصاصی",
        text: `پورسانت ${commission.recipient_name || "این شخص"} حذف شود؟`,
        showCancelButton: true,
        confirmButtonText: "حذف",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true
      })
      if (!confirmed.isConfirmed) return
      if (!commission.id) {
        this.selectedRow.commissions = this.selectedRow.commissions.filter(item => item !== commission)
        this.queueSave()
        return
      }
      await this.requestCommissionDeletion({ commission_id: commission.id })
    },

    commissionDefined(row) {
      return Number(row?.defaultCommissionValue) > 0
    },

    mapCommission(commission) {
      return {
        id: commission.id || null,
        recipient_type: commission.recipient_type,
        recipient_id: commission.recipient_id,
        recipient_name: commission.recipient_name,
        commission_type: commission.commission_type || "percent",
        commission_value: Number(commission.commission_value) || 0
      }
    },

    async deleteSavedCommission(entry) {
      const rows = entry?.rows || []
      if (!rows.length || this.commissionDeleting) return
      const count = rows.length
      const confirmed = await Swal.fire({
        icon: "warning",
        title: count > 1 ? "حذف پورسانت کلی" : "حذف پورسانت خدمت",
        text: count > 1
          ? `پورسانت ثبت‌شده از ${count.toLocaleString("fa-IR")} خدمت حذف می‌شود و درصد یا مبلغی باقی نمی‌ماند.`
          : `پورسانت «${entry.title || "این خدمت"}» حذف شود؟ درصد یا مبلغ این خدمت پاک می‌شود.`,
        showCancelButton: true,
        confirmButtonText: "حذف",
        cancelButtonText: "انصراف",
        confirmButtonColor: "#dc2626",
        reverseButtons: true
      })
      if (!confirmed.isConfirmed) return
      const ids = [...new Set(rows.map(row => row.id).filter(Boolean))]
      const removed = ids.length ? await this.requestCommissionDeletion({ inventory_ids: ids }) : true
      if (!removed) return
      rows.filter(row => !row.id).forEach(row => { row.defaultCommissionValue = 0 })
      if (rows.some(row => !row.id)) this.queueSave()
      this.defaultCommissionDraft.value = 0
    },

    async requestCommissionDeletion(payload) {
      this.commissionDeleting = true
      try {
        const { data } = await axios.delete(`${API}/inventory/commissions`, { data: payload })
        this.applyDeletedCommissions(data.items || [])
        this.applyDeletedSectionCommissions(data.sections || [])
        if (!this.hasUnsavedChanges) await this.fetchData({ keepState: true })
        return true
      } catch (error) {
        const errors = error?.response?.data?.errors || {}
        const first = Object.values(errors).flat()[0]
        const message = String(first || error?.response?.data?.message || "")
        Swal.fire({
          icon: "error",
          title: "پورسانت حذف نشد",
          text: /SQLSTATE|Connection:/i.test(message) ? "اتصال را بررسی کنید و دوباره تلاش کنید." : (message || "اتصال را بررسی کنید و دوباره تلاش کنید.")
        })
        return false
      } finally {
        this.commissionDeleting = false
      }
    },

    applyDeletedCommissions(items) {
      items.forEach(item => {
        const row = this.rows.find(current => Number(current.id) === Number(item.id))
        if (!row) return
        const serverCommissions = (item.commissions || []).map(commission => this.mapCommission(commission))
        const unsaved = (row.commissions || []).filter(commission => !commission.id && !serverCommissions.some(saved =>
          saved.recipient_type === commission.recipient_type && Number(saved.recipient_id) === Number(commission.recipient_id)
        ))
        row.defaultCommissionType = item.default_commission_type || row.defaultCommissionType || "percent"
        row.defaultCommissionValue = Number(item.default_commission_value) || 0
        row.commissions = [...serverCommissions, ...unsaved]
        row.save_version = item.save_version || row.save_version
        row.updated_at = item.updated_at || row.updated_at
        const saved = JSON.parse(this.savedItemPayloads[String(row.id)] || "{}")
        saved.default_commission_type = row.defaultCommissionType
        saved.default_commission_value = row.defaultCommissionValue
        saved.commissions = serverCommissions
        saved.save_version = row.save_version
        saved.updated_at = row.updated_at
        this.savedItemPayloads[String(row.id)] = JSON.stringify(saved)
      })
      this.refreshUnsavedFlag()
    },

    applyDeletedSectionCommissions(sections) {
      sections.forEach(item => {
        const section = this.sections.find(current => Number(current.id) === Number(item.id))
        if (!section) return
        const serverCommissions = (item.commissions || []).map(commission => this.mapCommission(commission))
        const unsaved = (section.commissions || []).filter(commission => !commission.id && !serverCommissions.some(saved =>
          saved.recipient_type === commission.recipient_type && Number(saved.recipient_id) === Number(commission.recipient_id)
        ))
        section.commissions = [...serverCommissions, ...unsaved]
        if (Object.prototype.hasOwnProperty.call(item, 'commission_type')) {
          section.commission_type = ['percent', 'fixed'].includes(item.commission_type) ? item.commission_type : null
          section.commission_value = section.commission_type ? (Number(item.commission_value) || 0) : null
        }
        section.save_version = item.save_version || section.save_version
        section.updated_at = item.updated_at || section.updated_at
        if (this.sectionCommissionModal.open && this.sectionCommissionModal.section === section) {
          const hasRule = this.sectionHasGeneralCommissionRule(section)
          this.sectionCommissionModal.mode = hasRule ? section.commission_type : 'inherit'
          this.sectionCommissionModal.value = hasRule ? (Number(section.commission_value) || 0) : 0
        }
      })
      this.refreshUnsavedFlag()
    },

    refreshUnsavedFlag() {
      const sectionsChanged = this.sections.some(section => !section.id
        || this.savedSectionPayloads[String(section.id)] !== JSON.stringify(this.sectionPayload(section)))
        || Object.keys(this.savedSectionPayloads).some(id => !this.sections.some(section => String(section.id) === id))
      const itemsChanged = this.rows.some(current => !current.id
        || this.savedItemPayloads[String(current.id)] !== JSON.stringify(this.itemPayload(current)))
        || Object.keys(this.savedItemPayloads).some(id => !this.rows.some(current => String(current.id) === id))
      this.hasUnsavedChanges = sectionsChanged || itemsChanged
      if (!this.hasUnsavedChanges && this.saveState !== "saving") this.saveState = "idle"
    },

    findRecipient(type, id) {
      const source = type === "doctor" ? this.doctors : type === "staff" ? this.staff : this.users
      return source.find(item => Number(item.id) === Number(id))
    },

    sectionKey(section) {
      return String(section.id || section.client_id)
    },

    rowSectionKey(row) {
      return String(row.section_id || "")
    },

    sectionItemCount(section) {
      const key = this.sectionKey(section)
      return this.rows.filter(row => this.rowSectionKey(row) === key).length
    },

    sectionNameForRow(row) {
      const section = this.sections.find(item => this.sectionKey(item) === this.rowSectionKey(row))
      if (!section) return "بدون گروه"
      return this.sectionLineage(section).map(item => item.name).filter(Boolean).join(" / ")
    },

    normalizeSearchText(value) {
      return String(value ?? "")
        .toLocaleLowerCase("fa")
        .replace(/[يى]/g, "ی")
        .replace(/ك/g, "ک")
        .replace(/[۰-۹٠-٩]/g, digit => "۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩".indexOf(digit) % 10)
        .replace(/[،,]/g, "")
        .replace(/\s+/g, " ")
        .trim()
    },

    // رسیدن به حداقل موجودی (نه فقط کمتر شدن از آن) هشدار زرد دارد؛ صفر مثل قبل قرمز است.
    stockClass(stock, minStock) {
      const current = Number(stock) || 0
      if (current <= 0) return "stock-zero"
      if (current <= (Number(minStock) || 0)) return "stock-low"
      return ""
    },

    chartStockClass(item) {
      return this.stockClass(item.chartStock, item.chartMinStock)
    },

    inventoryStockValue(row) {
      const stock = Number(row?.stock)
      if (!Number.isNaN(stock)) return stock

      const count = Number(row?.count)
      return Number.isNaN(count) ? 0 : count
    },

    inventoryMinStockValue(row) {
      const minStock = Number(row?.minStock)
      return Number.isNaN(minStock) ? 0 : minStock
    },

    getBarWidth(stock) {
      const value = Number(stock) || 0
      const maxStock = Math.max(...this.chartData.map(item => Number(item.chartStock) || 0), 1)
      if (value <= 0) return "34px"
      return `${Math.max((value / maxStock) * 100, 8)}%`
    },

    formatMoneyInput,
    onFixedCommissionInput(event, draft) {
      draft.value = applyMoneyInput(event.target)
    },

    formatNumberWithCommas(value) {
      if (value === null || value === undefined) return ""
      return value.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ",")
    },

    parseNumber(value) {
      if (!value) return 0
      const number = value.toString().replace(/,/g, "")
      return isNaN(number) ? 0 : Number(number)
    },

    onMoneyInput(event, row, key) {
      const value = this.parseNumber(event.target.value)
      row[key] = value
      event.target.value = this.formatNumberWithCommas(value)
    },

    commissionLabel(type, value) {
      const number = Number(value) || 0
      return type === "fixed" ? `${this.formatNumberWithCommas(number)} تومان` : `${number}%`
    },

    recipientTypeLabel(type) {
      return {
        doctor: "پزشک",
        staff: "پرسنل",
        user: "کاربر"
      }[type] || "معرف"
    }
  }
}
</script>

<style scoped>
@import '@/scss/main.scss';

/* تفکیک بصری گردش‌های افزایش و کاهش */
.movement-table tr.in td { background: #f0fdf4; }
.movement-table tr.out td { background: #fff5f5; }
.movement-table tr.in td:first-child { box-shadow: inset -4px 0 0 #86efac; }
.movement-table tr.out td:first-child { box-shadow: inset -4px 0 0 #fca5a5; }

.stock-cell{display:flex;align-items:center;justify-content:center;gap:7px}.stock-cell strong{min-width:34px;text-align:center}.stock-cell button{width:28px;height:28px;border:0;border-radius:8px;background:#dbeafe;color:#1d4ed8;font-size:18px;font-weight:900;cursor:pointer}.stock-movement-modal{width:min(570px,94vw)}.stock-current{margin:14px 0;padding:13px;border-radius:11px;background:#eff6ff;color:#1e40af;font-size:13px}.stock-current strong{font-size:19px}.stock-direction{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:14px}.stock-direction button{height:40px;border:1px solid #cbd5e1;border-radius:10px;background:#fff;color:#475569;font-family:inherit;font-weight:800;cursor:pointer}.stock-direction button.active{border-color:#2563eb;background:#2563eb;color:#fff}.stock-movement-modal textarea{min-height:66px;padding:9px;resize:vertical}.movement-history{display:grid;gap:8px;margin-top:18px}.movement-history>strong{color:#334155;font-size:13px}.movement-history>p{margin:0;color:#94a3b8;font-size:12px}.movement-row{display:grid;grid-template-columns:58px 1fr auto;gap:8px;align-items:center;padding:9px;border-radius:9px;background:#f8fafc;font-size:11px}.movement-row.in b{color:#15803d}.movement-row.out b{color:#dc2626}.movement-row span{color:#475569}.movement-row time{color:#94a3b8;font-size:10px}
.inventory-addons-btn{display:inline-flex;align-items:center;justify-content:center;gap:4px;min-height:32px;padding:0 8px;border:1px solid #c4b5fd;border-radius:8px;background:#faf5ff;color:#6d28d9;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer;white-space:nowrap}.inventory-addons-btn:hover{border-color:#8b5cf6;background:#f3e8ff}.inventory-addons-btn b{display:grid;place-items:center;min-width:17px;height:17px;border-radius:9px;background:#7c3aed;color:#fff}.inventory-addons-btn span{font-size:16px;line-height:1}.inventory-addons-modal{width:min(590px,94vw)}.inventory-addons-search{width:100%;box-sizing:border-box;margin-top:14px;padding:11px;border:1px solid #cbd5e1;border-radius:9px;font-family:inherit;text-align:right}.inventory-addons-help{margin:10px 0;color:#64748b;font-size:11px;line-height:1.8}.inventory-addons-list{max-height:360px;overflow:auto;border:1px solid #e2e8f0;border-radius:10px}.inventory-addon-option{display:flex;align-items:center;gap:10px;padding:11px;border-bottom:1px solid #edf2f7;cursor:pointer}.inventory-addon-option:last-child{border-bottom:0}.inventory-addon-option input{width:17px;height:17px;accent-color:#7c3aed}.inventory-addon-option span{display:grid;gap:3px;min-width:0}.inventory-addon-option strong{color:#1e293b;font-size:12px}.inventory-addon-option small{color:#64748b;font-size:10px}.inventory-addons-empty{margin:0;padding:20px;color:#94a3b8;text-align:center;font-size:12px}
.movement-history-head{display:flex;align-items:center;justify-content:space-between}.movement-history-head button{border:0;background:transparent;color:#2563eb;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.movement-page{display:grid;gap:16px;padding:18px;border:1px solid #dbeafe;border-radius:18px;background:#fff}.movement-filters{display:flex;align-items:end;gap:10px;flex-wrap:wrap;padding:14px;border-radius:13px;background:#f8fafc}.movement-filters label{display:grid;gap:5px;color:#64748b;font-size:11px;font-weight:800}.movement-filters input{height:37px;border:1px solid #cbd5e1;border-radius:8px;padding:0 9px;font-family:inherit}.movement-summary{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}.movement-summary article{display:grid;gap:5px;padding:14px;border:1px solid #e2e8f0;border-radius:12px;color:#64748b;font-size:11px}.movement-summary strong{font-size:20px;color:#0f172a}.movement-summary .in{border-color:#bbf7d0;background:#f0fdf4}.movement-summary .in strong{color:#15803d}.movement-summary .out{border-color:#fecaca;background:#fff7f7}.movement-summary .out strong{color:#dc2626}.movement-table-wrap{overflow:auto;border:1px solid #e2e8f0;border-radius:12px}.movement-table{width:100%;border-collapse:collapse}.movement-table th,.movement-table td{padding:12px;border-bottom:1px solid #e2e8f0;text-align:right;font-size:12px}.movement-table th{background:#f8fafc;color:#475569}.movement-table tr.in b{color:#15803d}.movement-table tr.out b{color:#dc2626}.movement-loading{padding:14px;color:#64748b;font-size:12px}@media(max-width:700px){.movement-summary{grid-template-columns:1fr}.movement-table{min-width:620px}}

.inventory-addons-page-btn,.face-problems-page-btn{display:inline-flex;align-items:center;gap:6px;min-height:38px;padding:0 11px;border:1px solid #c4b5fd;border-radius:10px;background:#faf5ff;color:#6d28d9;font-family:inherit;font-size:11px;font-weight:900;cursor:pointer}.inventory-addons-page-btn:hover{border-color:#8b5cf6;background:#f3e8ff}.face-problems-page-btn{border-color:#bfdbfe;background:#eff6ff;color:#1d4ed8}.face-problems-page-btn:hover{border-color:#60a5fa;background:#dbeafe}.inventory-addons-btn{gap:2px;width:38px;height:32px;min-height:32px;padding:0}.inventory-addons-btn span{font-size:14px}.inventory-addons-parent{width:100%;box-sizing:border-box;margin-top:14px;padding:11px;border:1px solid #cbd5e1;border-radius:9px;background:#fff;font-family:inherit;text-align:right}.face-problems-form{display:flex;gap:8px;margin-top:14px}.face-problems-form input{flex:1;min-width:0;height:38px;padding:0 11px;border:1px solid #cbd5e1;border-radius:9px;font-family:inherit}.face-problems-list{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;min-height:48px}.face-problems-list>span{display:inline-flex;align-items:center;gap:6px;padding:6px 8px 6px 10px;border:1px solid #dbeafe;border-radius:999px;background:#f8fbff;color:#1e3a8a;font-size:12px;font-weight:800}.face-problems-list>span button{width:20px;height:20px;border:0;border-radius:50%;background:#fee2e2;color:#dc2626;cursor:pointer}.face-problems-error{margin:10px 0 0;color:#dc2626;font-size:12px}.section-commission-modes{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:14px}.section-commission-modes label{display:flex!important;flex-direction:row!important;align-items:center;gap:8px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;color:#334155;font-size:12px;font-weight:800;cursor:pointer}.section-commission-modes label:has(input:checked){border-color:#93c5fd;background:#eff6ff;color:#1d4ed8}.section-commission-modes input[type=radio]{appearance:none!important;-webkit-appearance:none!important;width:16px!important;min-width:16px;max-width:16px;height:16px!important;min-height:16px!important;max-height:16px;margin:0!important;padding:0!important;border:2px solid #94a3b8!important;border-radius:50%!important;background:#fff!important;box-shadow:none!important;flex:0 0 16px;aspect-ratio:1/1;accent-color:#2563eb}.section-commission-modes input[type=radio]:checked{border-color:#2563eb!important;background:radial-gradient(circle at center,#2563eb 0 5px,#fff 5.5px)!important}.section-commission-modes input[type=radio]:focus,.section-commission-modes input[type=radio]:focus-visible{outline:2px solid rgba(37,99,235,.35);outline-offset:2px;box-shadow:none!important;border-radius:50%!important}.text-btn.danger{color:#dc2626}
.addon-manager-modal{width:min(980px,96vw)}.addon-manager-table{margin-top:16px;overflow:auto;border:1px solid #e2e8f0;border-radius:11px}
.bulk-price-trigger-btn{border:1px solid #a7f3d0;background:#ecfdf5;color:#047857;font-weight:900}.bulk-price-trigger-btn:hover{border-color:#34d399;background:#d1fae5}
.bulk-price-modal{width:min(680px,96vw)}.bulk-price-modal .modal-head small{display:block;color:#059669;font-size:11px;font-weight:900;margin-bottom:2px}
.bulk-price-empty-alert{margin-top:14px;padding:11px 13px;border:1px solid #fecaca;border-radius:10px;background:#fef2f2;color:#b91c1c;font-size:12px;font-weight:800}
.bulk-price-section{margin-top:15px;display:grid;gap:8px}.bulk-price-label,.bulk-price-input-label{color:#334155;font-size:12px;font-weight:900}
.bulk-price-modes{margin-top:0!important}
.bulk-price-input-wrap{display:flex;align-items:center;gap:8px;border:1px solid #cbd5e1;border-radius:10px;padding:0 12px;background:#fff}.bulk-price-input-wrap:focus-within{border-color:#2563eb;box-shadow:0 0 0 3px rgba(37,99,235,.12)}.bulk-price-input-wrap input{flex:1;min-width:0;height:40px;border:0!important;outline:0!important;box-shadow:none!important;background:transparent!important;font-family:inherit;font-size:14px;font-weight:900;color:#0f172a;text-align:right}.bulk-price-unit{color:#64748b;font-size:12px;font-weight:800;white-space:nowrap}
.bulk-price-hint{color:#64748b;font-size:11px;line-height:1.7}.bulk-price-field-error{margin:0;color:#dc2626;font-size:11px;font-weight:800}
.bulk-price-columns{display:grid;grid-template-columns:1fr 1fr;gap:10px}.bulk-price-check{display:flex;align-items:flex-start;gap:9px;padding:11px 12px;border:1px solid #e2e8f0;border-radius:10px;background:#f8fafc;cursor:pointer;transition:border-color .15s,background .15s}.bulk-price-check.checked{border-color:#93c5fd;background:#eff6ff}.bulk-price-check.disabled{opacity:.55;cursor:not-allowed}.bulk-price-check input{width:17px;height:17px;margin-top:2px;accent-color:#2563eb;flex:0 0 auto}.bulk-price-check span{display:grid;gap:3px}.bulk-price-check b{color:#0f172a;font-size:12px}.bulk-price-check small{color:#64748b;font-size:10px;line-height:1.5}
.bulk-price-preview-box{margin-top:16px;padding:12px;border:1px solid #bfdbfe;border-radius:11px;background:#f8fbff;display:grid;gap:9px}.bulk-price-preview-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.bulk-price-preview-head strong{color:#1e3a8a;font-size:12px}.bulk-price-preview-head span{padding:3px 8px;border-radius:999px;background:#dbeafe;color:#1d4ed8;font-size:11px;font-weight:900}
.bulk-price-preview-table{width:100%;border-collapse:collapse;font-size:11px;background:#fff;border:1px solid #e2e8f0;border-radius:8px;overflow:hidden}.bulk-price-preview-table th,.bulk-price-preview-table td{padding:7px 9px;border-bottom:1px solid #eef2f7;text-align:right}.bulk-price-preview-table th{background:#f8fafc;color:#475569;font-size:10px}.bulk-price-preview-table tr:last-child td{border-bottom:0}.bulk-price-preview-table s{color:#94a3b8;margin-left:5px}.bulk-price-preview-table b{color:#047857}.bulk-price-preview-table.compact{margin-top:8px}
.bulk-price-more-note{color:#64748b;font-size:11px;font-weight:700}
.bulk-price-confirm-card{margin-top:16px;padding:15px;border:1px solid #fcd34d;border-radius:12px;background:#fffbeb;display:grid;gap:12px}.bulk-price-confirm-title{color:#92400e;font-size:14px;font-weight:900}.bulk-price-confirm-desc{margin:0;color:#78350f;font-size:12px;line-height:1.8}
.bulk-price-confirm-summary{margin:0;display:grid;grid-template-columns:1fr 1fr;gap:8px}.bulk-price-confirm-summary>div{padding:9px 11px;border:1px solid #fde68a;border-radius:9px;background:#fff}.bulk-price-confirm-summary dt{color:#92400e;font-size:10px;font-weight:800;margin-bottom:3px}.bulk-price-confirm-summary dd{margin:0;color:#0f172a;font-size:12px;font-weight:900}.bulk-price-confirm-summary dd span{display:block;margin-top:2px;color:#64748b;font-size:10px;font-weight:700}
.bulk-price-confirm-preview{display:grid;gap:6px}
.bulk-price-history{margin-top:18px;padding-top:14px;border-top:1px solid #e2e8f0;display:grid;gap:9px}.bulk-price-history-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}.bulk-price-history-head strong{color:#334155;font-size:12px}.bulk-price-history-head small{color:#64748b;font-size:10px}.bulk-price-history-empty{margin:0;color:#94a3b8;font-size:11px}.bulk-price-history-list{list-style:none;margin:0;padding:0;display:grid;gap:7px}.bulk-price-history-list li{padding:9px 11px;border:1px solid #e2e8f0;border-radius:9px;background:#f8fafc}.bulk-price-history-row{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap}.bulk-price-history-row b{color:#047857;font-size:12px;margin-left:7px}.bulk-price-history-row span{color:#334155;font-size:11px;font-weight:700}.bulk-price-history-meta{display:flex;align-items:center;gap:8px}.bulk-price-history-meta small{color:#64748b;font-size:10px}.bulk-price-history-toggle{border:1px solid #bfdbfe;border-radius:7px;background:#eff6ff;color:#1d4ed8;padding:3px 8px;font-family:inherit;font-size:10px;font-weight:900;cursor:pointer}
@media(max-width:640px){.bulk-price-columns,.bulk-price-confirm-summary{grid-template-columns:1fr}}.addon-manager-row{display:grid;grid-template-columns:minmax(170px,1.7fr) minmax(90px,1fr) 92px repeat(3,minmax(90px,1fr)) 72px 34px;gap:8px;align-items:center;padding:9px;border-bottom:1px solid #edf2f7}.addon-manager-row:last-child{border-bottom:0}.addon-manager-head{background:#f8fafc;color:#475569;font-size:11px;font-weight:900}.addon-manager-row input[type="number"],.addon-manager-row input[type="text"]{width:100%;box-sizing:border-box;height:35px;border:1px solid #cbd5e1;border-radius:7px;padding:0 8px;font-family:inherit;text-align:right}.addon-active{display:flex;align-items:center;justify-content:center;gap:5px;color:#475569;font-size:11px;font-weight:800}.addon-active input{width:16px;height:16px;accent-color:#2563eb}.addon-delete{width:30px;height:30px;border:0;border-radius:7px;background:#fee2e2;color:#dc2626;font-size:18px;cursor:pointer}.addon-add-btn{margin-top:12px}@media(max-width:760px){.addon-manager-row{min-width:860px}}.addon-charge span{white-space:nowrap}

.inventory-page {
  display: grid;
  /* ستون ساختار خدمات باریک‌تر تا جدول آیتم‌ها جای بیشتری بگیرد. */
  grid-template-columns: minmax(330px, 390px) minmax(0, 1fr);
  direction: rtl;
  gap: 18px;
  padding: 18px 26px 28px;
  font-family: "Vazir";
  width: 100%;
  box-sizing: border-box;
  color: #172033;
}

.inventory-page.movement-page-active {
  grid-template-columns: minmax(0, 1fr);
}

.inventory-main.movement-mode {
  width: 100%;
}

.inventory-main.service-tags-mode {
  width: 100%;
}

.movement-page .panel-head {
  align-items: center;
}

::v-deep(.movement-filters .vpd-input-group) {
  width: 190px;
}

::v-deep(.movement-date-input) {
  width: 100% !important;
  height: 37px !important;
  border: 1px solid #cbd5e1 !important;
  border-radius: 8px !important;
  padding: 0 9px !important;
  background: #fff !important;
  color: #334155 !important;
  font-family: inherit !important;
  text-align: right !important;
}

:global(.movement-date-picker-popover),
:global(.movement-date-picker-popover .vpd-container) {
  z-index: 2147483006 !important;
}

.inventory-view-switch {
  grid-column: 1 / -1;
  display: grid;
  grid-template-columns: minmax(260px, 1fr) auto;
  gap: 18px;
  align-items: center;
  padding: 18px;
  border: 1px solid #dbeafe;
  border-radius: 18px;
  background:
    radial-gradient(circle at top right, rgba(37, 99, 235, .12), transparent 34%),
    linear-gradient(135deg, #ffffff, #f8fbff);
  box-shadow: 0 18px 45px rgba(15, 23, 42, .07);
}

.inventory-view-title span {
  display: inline-flex;
  margin-bottom: 6px;
  padding: 4px 10px;
  border-radius: 999px;
  background: #eff6ff;
  color: #2563eb;
  font-size: 11px;
  font-weight: 900;
}

.inventory-view-title h2 {
  margin: 0 0 6px;
  color: #0f172a;
  font-size: 22px;
}

.inventory-view-title p {
  margin: 0;
  color: #64748b;
  font-size: 13px;
  line-height: 1.8;
}

.inventory-tabs {
  display: grid;
  grid-template-columns: repeat(2, minmax(170px, 1fr));
  gap: 10px;
}

.inventory-tabs button {
  min-height: 82px;
  border: 1px solid #dfe7f2;
  border-radius: 16px;
  padding: 12px;
  background: #fff;
  color: #475569;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
  transition: transform .15s ease, border-color .15s ease, box-shadow .15s ease, background .15s ease;
}

.inventory-tabs button:hover {
  transform: translateY(-1px);
  border-color: #93c5fd;
  box-shadow: 0 12px 28px rgba(37, 99, 235, .11);
}

.inventory-tabs button.active {
  border-color: #2563eb;
  background: linear-gradient(135deg, #2563eb, #0f766e);
  color: #fff;
  box-shadow: 0 16px 34px rgba(37, 99, 235, .22);
}

.inventory-tabs span,
.inventory-tabs strong,
.inventory-tabs small {
  display: block;
}

.inventory-tabs span {
  margin-bottom: 5px;
  font-size: 11px;
  font-weight: 900;
  opacity: .84;
}

.inventory-tabs strong {
  font-size: 14px;
}

.inventory-tabs small {
  margin-top: 5px;
  font-size: 11px;
  line-height: 1.6;
  opacity: .8;
}

.section-panel,
.table-section,
.commission-panel,
.chart-section {
  background: #fff;
  border: 1px solid #dfe7f2;
  border-radius: 8px;
  padding: 16px;
  box-shadow: 0 14px 34px rgba(15, 23, 42, 0.06);
}

.section-panel {
  border-radius: 18px;
  padding: 18px 18px 16px;
  direction: rtl;
  text-align: right;
}

.inventory-main {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  align-items: start;
}

.inventory-main.chart-mode {
  grid-template-columns: minmax(0, 1fr);
}

.inventory-toolbar {
  grid-column: 1 / -1;
  display: grid;
  grid-template-columns: minmax(280px, 1fr) auto;
  gap: 12px;
  align-items: center;
  padding: 12px;
  border: 1px solid #dfe7f2;
  border-radius: 14px;
  background: #fff;
  box-shadow: 0 12px 28px rgba(15, 23, 42, .05);
}

.inventory-toolbar .inventory-search {
  margin-bottom: 0;
}

.inventory-inline-tabs {
  display: inline-flex;
  gap: 6px;
  padding: 5px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #f8fafc;
}

.inventory-inline-tabs button {
  border: 0;
  border-radius: 9px;
  width: 40px;
  height: 38px;
  display: grid;
  place-items: center;
  padding: 0;
  background: transparent;
  color: #64748b;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  white-space: nowrap;
  transition: background .15s ease, color .15s ease, box-shadow .15s ease;
}

.inventory-inline-tabs button svg {
  width: 20px;
  height: 20px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.inventory-inline-tabs button.active {
  background: linear-gradient(135deg, #2563eb, #0f766e);
  color: #fff;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .2);
}

.inventory-save-actions {
  grid-column: 1 / -1;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  justify-content: flex-start;
  padding-top: 10px;
  border-top: 1px solid #edf2f7;
}

.global-commission-btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-height: 38px;
  padding: 0 11px;
  border: 1px solid #bfdbfe;
  border-radius: 10px;
  background: #eff6ff;
  color: #1d4ed8;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.global-commission-btn:hover {
  border-color: #60a5fa;
  background: #dbeafe;
}

.global-commission-btn svg {
  width: 17px;
  height: 17px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
}

.service-tags-page-btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  min-height: 38px;
  padding: 0 11px;
  border: 1px solid #c4b5fd;
  border-radius: 10px;
  background: #f5f3ff;
  color: #6d28d9;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.service-tags-page-btn:hover { background: #ede9fe; border-color: #a78bfa; }

.save-status {
  min-width: 112px;
  border-radius: 999px;
  padding: 7px 10px;
  background: #f1f5f9;
  color: #64748b;
  font-size: 11px;
  font-weight: 900;
  text-align: center;
  white-space: nowrap;
}

.save-status.dirty,
.save-status.error {
  background: #fff7ed;
  color: #ea580c;
}

.save-status.saving {
  background: #eff6ff;
  color: #2563eb;
}

.save-status.saved {
  background: #dcfce7;
  color: #15803d;
}

.save-reminder {
  color: #b45309;
  font-size: 11px;
  font-weight: 900;
  white-space: nowrap;
}

.save-inventory-btn {
  border: 0;
  border-radius: 11px;
  padding: 11px 15px;
  background: linear-gradient(135deg, #16a34a, #0f766e);
  color: #fff;
  cursor: pointer;
  font-family: inherit;
  font-size: 12px;
  font-weight: 900;
  box-shadow: 0 10px 22px rgba(22, 163, 74, .2);
  white-space: nowrap;
}

.save-inventory-btn:not(:disabled) {
  animation: inventory-save-attention 1.7s ease-in-out infinite;
}

@keyframes inventory-save-attention {
  50% { box-shadow: 0 0 0 5px rgba(22, 163, 74, .13), 0 10px 22px rgba(22, 163, 74, .25); }
}

.save-inventory-btn:disabled {
  cursor: not-allowed;
  opacity: .55;
  box-shadow: none;
}

.table-section,
.chart-section {
  grid-column: 1;
}

.inventory-main.chart-mode .chart-section {
  grid-column: 1;
}

.panel-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 14px;
}

.panel-actions {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.panel-head.compact {
  margin-bottom: 10px;
}

.chart-head {
  align-items: flex-start;
  border-bottom: 1px solid #edf2f7;
  padding-bottom: 12px;
}

.chart-head > h3 {
  display: none;
}

.chart-head-copy h3 {
  margin: 0 0 6px;
  color: #0f172a;
  font-size: 20px;
}

.chart-head-copy p {
  margin: 0;
  color: #64748b;
  font-size: 12px;
  line-height: 1.8;
}

.inventory-search {
  position: relative;
  display: flex;
  align-items: center;
  margin-bottom: 16px;
}

.inventory-search input {
  min-height: 44px;
  padding: 8px 42px 8px 116px;
  border-color: #bfcee0;
  background: #f8fbff;
  text-align: right;
}

.inventory-search input::-webkit-search-cancel-button {
  display: none;
}

.search-icon {
  position: absolute;
  right: 14px;
  z-index: 1;
  color: #64748b;
  font-size: 24px;
  line-height: 1;
  pointer-events: none;
}

.search-result-count {
  position: absolute;
  left: 43px;
  color: #64748b;
  font-size: 11px;
  font-weight: 800;
  white-space: nowrap;
}

.search-clear {
  position: absolute;
  left: 10px;
  width: 26px;
  height: 26px;
  border: 0;
  border-radius: 6px;
  background: #e8eef6;
  color: #475569;
  cursor: pointer;
  font-size: 18px;
  line-height: 24px;
}

.row-section-name {
  display: block;
  margin-top: 4px;
  color: #64748b;
  font-size: 10px;
  font-weight: 700;
  text-align: right;
}

h3 {
  margin: 0;
  font-size: 17px;
  font-weight: 800;
  color: #111827;
}

p {
  margin: 6px 0 0;
  color: #6b7890;
  font-size: 12px;
  line-height: 1.8;
}

.inventory-structure-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 10px;
  padding-bottom: 8px;
}

.inventory-structure-head h3 {
  margin: 0;
  color: #1f2937;
  font-size: 17px;
  font-weight: 1000;
  text-align: right;
}

.structure-add-root-btn {
  width: 40px;
  height: 40px;
  flex: 0 0 40px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 10px;
  background: #2563eb;
  color: #fff;
  cursor: pointer;
}
.structure-add-root-btn:hover { background: #1d4ed8; }
.structure-add-root-btn:disabled { opacity: .45; cursor: not-allowed; }
.structure-add-root-btn span { font-size: 22px; line-height: 1; }
.panel-head.table-panel-head { justify-content: flex-start; margin-bottom: 10px; }
.panel-head.table-panel-head:empty { display: none; }

.structure-expand-all-btn {
  width: 40px;
  height: 40px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 1px solid #dbe4ef;
  border-radius: 10px;
  background: #f8fafc;
  color: #334155;
  cursor: pointer;
  flex: 0 0 40px;
}
.structure-expand-all-btn svg {
  width: 18px;
  height: 18px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2.2;
  stroke-linecap: round;
  stroke-linejoin: round;
  transition: transform .16s ease;
}
.structure-expand-all-btn.expanded svg {
  transform: rotate(90deg);
}
.structure-expand-all-btn:hover:not(:disabled) {
  border-color: #93c5fd;
  background: #eff6ff;
  color: #1d4ed8;
}
.structure-expand-all-btn:disabled {
  opacity: .4;
  cursor: default;
}

.inventory-tree-frame {
  position: relative;
}

/* با زیرشاخه‌های زیاد درخت بلند نمی‌شود و اسکرول خودش را دارد. */
.inventory-tree {
  display: flex;
  flex-direction: column;
  gap: 5px;
  max-height: min(430px, 60vh);
  overflow-x: hidden;
  overflow-y: auto;
  overscroll-behavior: contain;
  scrollbar-width: thin;
  scrollbar-color: #cbd5e1 transparent;
}

.tree-node {
  min-height: 42px;
  min-width: 0;
  display: flex;
  align-items: center;
  gap: 6px;
  padding: 0 10px;
  /* تورفتگی زیرشاخه‌های خیلی عمیق محدود می‌شود تا ردیف پهن نشود. */
  padding-right: calc(10px + (min(var(--tree-depth), 6) * 16px));
  border: 1px solid transparent;
  border-radius: 10px;
  background: transparent;
  cursor: pointer;
  transition: background-color .16s ease, border-color .16s ease;
}

.tree-node:hover {
  background: #f8fafc;
}

.tree-node.active {
  background: #eaf3ff;
}

.tree-more-btn,
.tree-add-btn,
.tree-toggle-btn,
.tree-photo-btn,
.tree-commission-btn,
.tree-bulk-price-btn {
  flex: 0 0 auto;
  border: 0;
  background: transparent;
  font-family: inherit;
  cursor: pointer;
}

.tree-photo-btn,
.tree-commission-btn,
.tree-bulk-price-btn {
  position: relative;
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border-radius: 6px;
  color: #2563eb;
}

.tree-bulk-price-btn {
  color: #059669;
}

.tree-bulk-price-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.8;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.tree-bulk-price-btn:hover {
  background: #ecfdf5;
}

.tree-commission-btn {
  color: #94a3b8;
}

.tree-commission-btn.active {
  color: #0f766e;
}

.tree-commission-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.7;
  stroke-linecap: round;
}

.tree-commission-btn:hover {
  background: #eef2f7;
}

.tree-commission-active-mark {
  position: absolute;
  inset: auto 0 0 auto;
  width: 11px;
  height: 11px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #ccfbf1;
  color: #0f766e;
  font-style: normal;
  font-size: 8px;
  font-weight: 900;
  line-height: 1;
  box-shadow: 0 0 0 1px #99f6e4;
}

.tree-photo-btn {
  position: relative;
  width: 22px;
  height: 22px;
  display: grid;
  place-items: center;
  border-radius: 6px;
  color: #2563eb;
}

.tree-photo-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.7;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.tree-photo-btn:hover {
  background: #eef2f7;
}

.tree-photo-btn.off {
  color: #94a3b8;
}

.tree-photo-off-mark {
  position: absolute;
  inset: auto 1px 0 auto;
  width: 11px;
  height: 11px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #fee2e2;
  color: #dc2626;
  font-style: normal;
  font-size: 10px;
  font-weight: 900;
  line-height: 1;
  box-shadow: 0 0 0 1px #fecaca;
}

.tree-more-btn {
  color: #cbd5e1;
  font-size: 16px;
  font-weight: 600;
  line-height: 1;
}

.tree-add-btn {
  color: #2563eb;
  font-size: 16px;
  font-weight: 1000;
}

.tree-add-btn:disabled {
  color: transparent;
  cursor: default;
}

.tree-toggle-btn {
  width: 16px;
  height: 16px;
  position: relative;
}

.tree-toggle-btn::before {
  content: "";
  position: absolute;
  inset: 5px 5px;
  border-top: 4px solid #94a3b8;
  border-right: 3.5px solid transparent;
  border-left: 3.5px solid transparent;
  transition: transform .16s ease;
}

.tree-toggle-btn.open::before {
  transform: rotate(90deg);
}

.tree-toggle-btn:disabled::before {
  opacity: 0;
}

.tree-dot {
  flex: 0 0 7px;
  width: 7px;
  height: 7px;
  border-radius: 999px;
  background: #cbd5e1;
}

.tree-node input {
  flex: 0 1 auto;
  width: auto;
  min-width: 70px;
  max-width: 150px;
  height: 32px;
  padding: 0;
  border: 0;
  background: transparent;
  color: #374151;
  font-family: inherit;
  font-size: 13px;
  font-weight: 900;
  text-align: right;
  text-overflow: ellipsis;
  white-space: nowrap;
  outline: none;
}


.tree-node.leaf input {
  font-size: 12px;
}

.tree-node.active input {
  color: #1d4ed8;
}

/* عدد کوچک کم‌موجودی کنار درخت؛ قرمز یعنی آیتمی تمام شده است. */
.tree-low-count {
  flex: 0 0 auto;
  display: grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: 999px;
  background: #fef9c3;
  color: #a16207;
  font-size: 10px;
  font-weight: 900;
}

.tree-low-count.zero {
  background: #fee2e2;
  color: #b91c1c;
}

/* دکمهٔ کوچک و کم‌رنگ نمایش همهٔ کم‌موجودی‌ها */
.inventory-search.has-low-stock input { padding-left: 146px; }
.inventory-search.has-low-stock .search-clear { left: 40px; }
.inventory-search.has-low-stock .search-result-count { left: 73px; }

.low-stock-toggle {
  position: absolute;
  left: 10px;
  z-index: 1;
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #d4b106;
  opacity: .55;
  cursor: pointer;
  transition: opacity .15s ease, background .15s ease;
}

.low-stock-toggle:hover,
.low-stock-toggle.active {
  opacity: 1;
  background: #fefce8;
}

.low-stock-toggle svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.row-section-link {
  border: 0;
  padding: 0;
  background: transparent;
  color: #2563eb;
  font-family: inherit;
  cursor: pointer;
}

.row-section-link:hover {
  text-decoration: underline;
}

tbody tr.row-flash td {
  animation: row-flash 2.4s ease;
}

@keyframes row-flash {
  0%, 35% { background: #fde68a; }
  100% { background: inherit; }
}

.tree-count {
  flex: 0 0 28px;
  display: grid;
  place-items: center;
  min-width: 28px;
  height: 28px;
  border-radius: 999px;
  background: #eef2f7;
  color: #64748b;
  font-size: 12px;
  font-weight: 900;
}

.tree-spacer {
  flex: 1 1 auto;
  min-width: 8px;
}

.tree-empty {
  display: grid;
  place-items: center;
  min-height: 46px;
  border: 1px dashed #cbd5e1;
  border-radius: 8px;
  color: #94a3b8;
  font-size: 10px;
  font-weight: 900;
}

.inventory-branch-message {
  min-height: 120px;
  display: grid;
  place-items: center;
  gap: 8px;
  padding: 22px;
  border: 1px dashed #cbd5e1;
  border-radius: 12px;
  background: #f8fbff;
  color: #64748b;
  text-align: center;
}

.inventory-branch-message strong {
  color: #1f2937;
  font-size: 14px;
  font-weight: 1000;
}

.inventory-branch-message span {
  max-width: 520px;
  font-size: 12px;
  font-weight: 800;
  line-height: 1.9;
}

.table-scroll-shell {
  position: relative;
  min-width: 0;
}

/* جدول خدمات ارتفاع محدود به صفحه دارد تا اسکرول چپ/راست همیشه پایین همان کادرِ دیده‌شده باشد،
   نه انتهای جدول؛ سربرگ ستون‌ها هم هنگام پیمایش بالا می‌چسبد. */
.table-wrap {
  overflow: auto;
  max-height: calc(100vh - 150px);
  max-height: calc(100dvh - 150px);
  min-height: 260px;
  border: 1px solid #e7edf5;
  border-radius: 8px;
  background: #fff;
  overscroll-behavior: contain;
}

.table-wrap > table > thead th {
  position: sticky;
  top: 0;
  z-index: 3;
  box-shadow: inset 0 -1px 0 #e2e8f0;
}

/* اسکرول‌بار همیشه دیده شود (حتی در مک که اسکرول‌بارها پنهان‌اند). */
.table-wrap::-webkit-scrollbar {
  width: 12px;
  height: 14px;
}

.table-wrap::-webkit-scrollbar-track {
  background: #eef2f7;
  border-radius: 999px;
}

.table-wrap::-webkit-scrollbar-thumb {
  background: #94a3b8;
  border: 3px solid #eef2f7;
  border-radius: 999px;
}

.table-wrap::-webkit-scrollbar-thumb:hover {
  background: #64748b;
}

.table-wrap::-webkit-scrollbar-corner {
  background: #eef2f7;
}

table {
  width: 100%;
  min-width: 1320px;
  border-collapse: collapse;
  table-layout: fixed;
}

.name-col {
  width: 15%;
}

.tags-col {
  width: 17%;
}

.addons-col {
  width: 72px;
}

.money-col {
  width: 10%;
}

.min-col {
  width: 7%;
}

.stock-col {
  width: 9%;
}

.followup-col {
  width: 8%;
}

.commission-col {
  width: 16%;
}

.active-col {
  width: 58px;
}

.qty-col {
  width: 72px;
}

.qty-toggle-cell {
  text-align: center;
}

.row-qty-btn {
  position: relative;
  width: 30px;
  height: 30px;
  display: grid;
  place-items: center;
  margin: 0 auto;
  padding: 0;
  border: 1px solid #bfdbfe;
  border-radius: 8px;
  background: #eff6ff;
  color: #2563eb;
  cursor: pointer;
}

.row-qty-btn svg {
  width: 15px;
  height: 15px;
  fill: none;
  stroke: currentColor;
  stroke-width: 1.7;
  stroke-linecap: round;
  stroke-linejoin: round;
}

.row-qty-btn:hover {
  border-color: #60a5fa;
  background: #dbeafe;
}

.row-qty-btn.off {
  border-color: #e2e8f0;
  background: #f8fafc;
  color: #94a3b8;
}

.row-qty-off-mark {
  position: absolute;
  inset: auto 1px 0 auto;
  width: 11px;
  height: 11px;
  display: grid;
  place-items: center;
  border-radius: 50%;
  background: #fee2e2;
  color: #dc2626;
  font-style: normal;
  font-size: 10px;
  font-weight: 900;
  line-height: 1;
  box-shadow: 0 0 0 1px #fecaca;
}

.booking-col {
  width: 116px;
}

.action-col {
  width: 76px;
}

.row-actions { display:flex; align-items:center; justify-content:center; gap:5px; }
.row-duplicate { width:30px; height:30px; display:grid; place-items:center; padding:0; border:1px solid #bfdbfe; border-radius:8px; background:#eff6ff; color:#2563eb; font-family:inherit; font-size:16px; font-weight:900; cursor:pointer; }
.row-duplicate:hover { border-color:#60a5fa; background:#dbeafe; color:#1d4ed8; }

.booking-table-cell {
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 5px 6px;
  border: 1px solid #e2e8f0;
  border-radius: 9px;
  background: #f8fafc;
  color: #64748b;
  cursor: pointer;
  text-align: right;
}

.booking-table-cell:hover { border-color: #93c5fd; background: #eff6ff; color: #1d4ed8; }
.booking-table-cell.enabled { border-color: #bbf7d0; background: #f0fdf4; color: #15803d; }
.booking-table-icon { width: 22px; height: 22px; display: grid; place-items: center; flex: 0 0 22px; border-radius: 7px; background: #e2e8f0; font-size: 12px; font-weight: 900; }
.booking-table-cell.enabled .booking-table-icon { background: #22c55e; color: #fff; }
.booking-table-cell b, .booking-table-cell small { display: block; white-space: nowrap; }
.booking-table-cell b { font-size: 10px; }
.booking-table-cell small { margin-top: 2px; font-size: 8px; color: inherit; opacity: .75; }

th,
td {
  border-bottom: 1px solid #e8eef6;
  padding: 10px 8px;
  text-align: center !important;
  vertical-align: middle;
}

th {
  color: #415066;
  font-size: 12px;
  font-weight: 800;
  background: #f6f9fd;
  white-space: nowrap;
  text-align: center !important;
}

/* Beat global RTL `th/td { text-align: right !important }` so headers match centered columns. */
.table-wrap th,
.table-wrap td {
  text-align: center !important;
}

tbody tr {
  cursor: pointer;
  transition: background .16s ease;
}

tbody tr:hover td {
  background: #fafcff;
}

tr.selected td {
  background: #edf6ff;
}

input,
select {
  font-family: inherit !important;
  width: 100%;
  min-height: 34px;
  padding: 6px 9px;
  font-size: 12px;
  text-align: center;
  border: 1px solid #cbd8e8;
  border-radius: 6px;
  background: #fff;
  box-sizing: border-box;
  color: #111827;
  outline: none;
  transition: border-color .15s ease, box-shadow .15s ease;
}

td:first-child input {
  text-align: center;
}

input:focus,
select:focus {
  border-color: #2563eb;
  box-shadow: 0 0 0 3px rgba(37, 99, 235, .12);
}

.mobile-service-tags {
  overflow: hidden;
}

.service-tags-compact {
  width: 100%;
  min-width: 0;
  height: 38px;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  padding: 0 9px;
  border: 1px solid #d8e3f3;
  border-radius: 10px;
  background: #f5f9ff;
  color: #1e4fbf;
  font: inherit;
  font-size: 12px;
  font-weight: 700;
  cursor: pointer;
}
.service-tags-compact span { min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.service-tags-compact b { flex: 0 0 auto; padding: 1px 7px; border-radius: 99px; background: #2563eb; color: #fff; font-size: 11px; }
.service-tags-compact.empty { border-style: dashed; background: transparent; color: #64748b; font-weight: 400; }
.service-tags-compact:hover { border-color: #7aa7f8; }

.service-tag-popover-backdrop {
  position: fixed;
  z-index: 1000;
  inset: 0;
  background: transparent;
}

.service-tag-popover {
  position: fixed;
  z-index: 1001;
  width: 320px;
  max-width: calc(100vw - 24px);
  max-height: min(380px, 60vh);
  display: flex;
  flex-direction: column;
  gap: 8px;
  padding: 10px;
  border: 1px solid #bfdbfe;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 20px 48px rgba(15, 23, 42, .2);
}

.service-tag-selected { display: flex; flex-wrap: wrap; gap: 6px; max-height: 130px; overflow: auto; flex: 0 0 auto; }
.service-tag-selected > span { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 99px; background: #e8f0ff; color: #1e4fbf; font-size: 12px; font-weight: 700; }
.service-tag-selected button { width: 20px; height: 20px; padding: 0; border: 0; border-radius: 50%; background: transparent; color: inherit; font-size: 15px; line-height: 1; cursor: pointer; }
.service-tag-selected button:hover { background: #fee2e2; color: #dc2626; }
.service-tag-popover > input { flex: 0 0 auto; height: 38px; padding: 0 10px; border: 1px solid #dbe4ef; border-radius: 10px; font: inherit; font-size: 12px; text-align: right; }
.service-tag-options { min-height: 60px; overflow: auto; }
.service-tag-options button {
  width: 100%;
  min-height: 34px;
  padding: 7px 10px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  color: #334155;
  cursor: pointer;
  font: inherit;
  font-size: 12px;
  text-align: right;
}
.service-tag-options button:hover { background: #eff6ff; color: #1d4ed8; }

.service-tag-popover small {
  display: block;
  padding: 10px;
  color: #64748b;
  font-size: 11px;
  line-height: 1.8;
  text-align: center;
}

.check {
  width: 18px;
  min-height: 18px;
  accent-color: #2563eb;
}

.commission-chip {
  font-family: inherit !important;
  width: 100%;
  min-height: 38px;
  border: 1px solid #bfdbfe;
  border-radius: 7px;
  background: #eff6ff;
  color: #1d4ed8;
  cursor: pointer;
  font-weight: 900;
  font-size: 11px;
  transition: background .15s ease, border-color .15s ease, transform .12s ease;
}

.commission-chip small,
.commission-chip strong {
  display: block;
}

.commission-chip small {
  margin-bottom: 2px;
  color: #64748b;
  font-size: 8px;
  font-weight: 800;
}

.commission-chip strong {
  color: #1d4ed8;
  font-size: 11px;
}

.bulk-commission-bar {
  display: grid;
  grid-template-columns: minmax(170px, 1.15fr) 150px minmax(150px, .95fr) 110px 110px auto;
  align-items: center;
  gap: 8px;
  margin: 12px 0;
  padding: 10px;
  border: 1px solid #dbe7f5;
  border-radius: 10px;
  background: #f8fbff;
}

.bulk-commission-copy {
  display: grid;
  gap: 2px;
  min-width: 0;
  text-align: right;
}

.bulk-commission-copy strong {
  color: #172033;
  font-size: 13px;
  font-weight: 900;
}

.bulk-commission-copy span {
  overflow: hidden;
  color: #64748b;
  font-size: 10px;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bulk-commission-bar select,
.bulk-commission-bar input {
  min-height: 36px;
}

.bulk-commission-bar .text-btn {
  height: 36px;
  white-space: nowrap;
}

.bulk-commission-bar > select:nth-of-type(2) {
  grid-column: auto;
}

.commission-chip:hover {
  background: #dbeafe;
  border-color: #93c5fd;
}

.commission-cell {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 4px;
  width: 100%;
  min-width: 0;
}

.commission-cell .commission-chip {
  flex: 1;
  width: auto;
  min-width: 0;
}

.commission-delete {
  flex: 0 0 auto;
  width: auto;
  min-width: 46px;
  height: 30px;
  padding: 0 8px;
  border: 0;
  border-radius: 7px;
  background: #fee2e2;
  color: #b91c1c;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.commission-delete:disabled {
  opacity: .55;
  cursor: wait;
}

.saved-commission-list {
  margin-top: 12px;
}

.saved-commission-list .commission-list {
  max-height: 220px;
  overflow: auto;
}

.commission-item.is-global {
  border-color: #bfdbfe;
  background: #f8fbff;
}

.commission-item button.commission-delete {
  width: auto;
  min-width: 46px;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
}

.commission-form {
  display: grid;
  grid-template-columns: 90px minmax(0, 1fr);
  gap: 8px;
  direction: rtl;
}

.commission-form select:first-child {
  grid-column: 1 / -1;
  text-align: right;
}

.commission-form select:nth-of-type(2) {
  grid-column: 1;
}

.commission-form input {
  grid-column: 2;
}

.commission-form .text-btn {
  grid-column: 1 / -1;
}

.commission-panel {
  text-align: right;
}

.commission-panel input,
.commission-panel select {
  text-align: right;
  font-size: 12px;
  font-weight: 700;
}

.default-box {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: linear-gradient(180deg, #f8fbff 0%, #f3f7fc 100%);
  border: 1px solid #e0e8f3;
  border-radius: 8px;
  padding: 12px;
  margin-bottom: 14px;
}

.default-box > div {
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.default-box span {
  color: #66758d;
  font-size: 12px;
  font-weight: 800;
}

.default-box strong {
  color: #0f172a;
  font-size: 15px;
}

.edit-default-btn {
  min-height: 34px;
  padding: 0 11px;
  border: 1px solid #93c5fd;
  border-radius: 7px;
  background: #eff6ff;
  color: #1d4ed8;
  cursor: pointer;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  white-space: nowrap;
}

.edit-default-btn:hover {
  border-color: #60a5fa;
  background: #dbeafe;
}

.default-help {
  margin: -5px 0 14px;
  padding: 8px 10px;
  border-right: 3px solid #60a5fa;
  border-radius: 5px;
  background: #f8fbff;
  color: #64748b;
  font-size: 11px;
}

.commission-list {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-top: 12px;
}

.commission-item {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto 30px;
  align-items: center;
  gap: 10px;
  border: 1px solid #e5ecf5;
  border-radius: 8px;
  padding: 11px;
  background: #fbfdff;
  text-align: right;
}

.commission-item div {
  display: flex;
  flex-direction: column;
  gap: 3px;
}

.commission-item span,
.empty-state,
.empty-cell {
  color: #64748b;
  font-size: 12px;
  line-height: 1.8;
}

.commission-item strong {
  color: #1f2937;
  font-size: 12px;
  font-weight: 900;
}

.commission-item b {
  color: #2563eb;
  background: #eff6ff;
  border-radius: 999px;
  padding: 5px 9px;
  font-size: 12px;
  white-space: nowrap;
}

.commission-item button,
.row-remove {
  border: 0;
  background: #fee2e2;
  color: #dc2626;
  border-radius: 6px;
  width: 28px;
  height: 28px;
  cursor: pointer;
}

.icon-btn,
.text-btn {
  border: 0;
  border-radius: 7px;
  min-height: 34px;
  cursor: pointer;
  font-weight: 800;
  transition: transform .12s ease, box-shadow .16s ease, background .16s ease;
}

.icon-btn {
  width: 34px;
  font-size: 17px;
}

.text-btn {
  padding: 0 12px;
}

.primary {
  background: #2563eb;
  color: #fff;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .24);
}

.primary:hover {
  background: #1d4ed8;
}

.ghost {
  background: #f1f5f9;
  color: #475569;
}

.ghost:hover {
  background: #e2e8f0;
}

.modal-backdrop {
  position: fixed;
  inset: 0;
  z-index: 1000;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 18px;
  background: rgba(15, 23, 42, .34);
  backdrop-filter: blur(3px);
}

.commission-modal {
  width: min(760px, 100%);
  max-height: min(86vh, 780px);
  overflow: auto;
  background: #fff;
  border: 1px solid #dbe6f3;
  border-radius: 10px;
  box-shadow: 0 28px 70px rgba(15, 23, 42, .24);
  padding: 18px;
  direction: rtl;
  text-align: right;
}

.commission-level-tabs {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 7px;
  margin-top: 14px;
  padding: 6px;
  border: 1px solid #e2e8f0;
  border-radius: 12px;
  background: #f8fafc;
}

.commission-level-tabs button {
  min-height: 36px;
  border: 0;
  border-radius: 9px;
  background: transparent;
  color: #64748b;
  font-family: inherit;
  font-size: 11px;
  font-weight: 900;
  cursor: pointer;
}

.commission-level-tabs button.active {
  background: #2563eb;
  color: #fff;
  box-shadow: 0 8px 18px rgba(37, 99, 235, .18);
}

.commission-level-tabs button:disabled {
  cursor: not-allowed;
  opacity: .45;
}

.modal-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  padding-bottom: 14px;
  border-bottom: 1px solid #e7edf5;
}

.modal-close {
  font-family: inherit !important;
  width: 34px;
  height: 34px;
  border: 0;
  border-radius: 8px;
  background: #f1f5f9;
  color: #64748b;
  cursor: pointer;
  font-size: 20px;
  line-height: 34px;
}

.modal-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-top: 16px;
}

.modal-grid label {
  display: flex;
  flex-direction: column;
  gap: 7px;
  color: #475569;
  font-size: 12px;
  font-weight: 900;
}

.modal-grid input,
.modal-grid select {
  text-align: right;
}

.modal-preview {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 14px;
  padding: 12px;
  border: 1px solid #dbeafe;
  border-radius: 8px;
  background: #eff6ff;
}

.modal-preview span {
  color: #475569;
  font-size: 12px;
  font-weight: 800;
}

.modal-preview strong {
  color: #1d4ed8;
  font-size: 16px;
  font-weight: 900;
}

.person-commission-box {
  margin-top: 14px;
  padding: 12px;
  border: 1px solid #e2e8f0;
  border-radius: 10px;
  background: #fbfdff;
}

.section-general-commission-box {
  margin-top: 4px;
  padding: 12px;
  border: 1px solid #dbeafe;
  border-radius: 10px;
  background: #f8fbff;
}

.section-person-commission-box {
  border-color: #fde68a;
  background: #fffbeb;
}

.tree-commission-btn.has-personal {
  color: #b45309;
}
.tree-commission-btn.has-personal.active {
  color: #b45309;
}

.person-commission-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 10px;
}

.person-commission-head strong {
  color: #172033;
  font-size: 13px;
  font-weight: 900;
}

.person-commission-head span {
  min-width: 0;
  overflow: hidden;
  color: #64748b;
  font-size: 11px;
  font-weight: 800;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.commission-list.compact {
  max-height: 170px;
  overflow: auto;
}

.modal-actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
  margin-top: 16px;
}

.delete-section-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  width: 100%;
  min-height: 40px;
  margin-top: 16px;
  border: 1px solid #fecaca;
  border-radius: 7px;
  background: #fff1f2;
  color: #dc2626;
  cursor: pointer;
  font-size: 12px;
  font-family: inherit;
  font-weight: 900;
  transition: background .15s ease, border-color .15s ease, transform .12s ease;
}

.delete-section-btn:hover {
  border-color: #fca5a5;
  background: #fee2e2;
}

.delete-section-btn span {
  font-size: 18px;
  line-height: 1;
}

.stock-low {
  background: #fef08a;
  color: #854d0e;
  font-weight: 800;
}

/* کالایی که به حداقل موجودی رسیده، کل ردیفش زرد می‌شود. */
tbody tr.stock-low-row td,
tbody tr.stock-low-row:hover td {
  background: #fefce8;
}

tbody tr.stock-low-row td:first-child {
  box-shadow: inset -4px 0 0 #facc15;
}

tr.selected.stock-low-row td {
  background: #fef9c3;
}

.stock-zero {
  background: #fee2e2;
  font-weight: 800;
}

.chart-box {
  display: flex;
  flex-direction: column;
  gap: 12px;
  overflow-x: auto;
  padding: 8px 2px 2px;
}

.bar-row {
  display: grid;
  grid-template-columns: 190px minmax(220px, 1fr);
  align-items: center;
  gap: 14px;
  padding: 10px;
  border: 1px solid #edf2f7;
  border-radius: 14px;
  background: #fbfdff;
}

.bar-label {
  color: #475569;
  font-size: 12px;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.bar-wrapper {
  background: #eef3f9;
  border-radius: 999px;
  min-height: 34px;
  overflow: hidden;
}

.bar {
  height: 34px;
  line-height: 34px;
  background: linear-gradient(90deg, #16a34a, #22c55e);
  color: #fff;
  text-align: center;
  border-radius: 999px;
  min-width: 34px;
  font-weight: 800;
  box-shadow: inset 0 -8px 16px rgba(15, 23, 42, .12);
}

.bar.stock-low,
.bar.yellow {
  background: #facc15;
  color: #1f2937;
}

.bar.stock-zero,
.bar.red {
  background: #dc2626;
  color: #fff;
}

.booking-settings-modal { max-width: 820px; width: min(92vw, 820px); max-height: 88vh; overflow: auto; padding: 0; border-radius: 18px; font-size: 12px; }
.booking-settings-btn { border:1px solid #bfdbfe; border-radius:7px; min-height:28px; padding:0 9px; background:#eff6ff; color:#1d4ed8; font-size:11px; font-weight:800; cursor:pointer; white-space:nowrap; }
.booking-settings-btn:hover { background:#dbeafe; }
.structure-title-wrap { display:flex; align-items:center; justify-content:flex-start; gap:8px; }
.inventory-structure-head { position:relative; border-bottom:2px solid color-mix(in srgb, var(--section-accent, #2563eb) 25%, #e2e8f0); }
.tree-node { border-right:3px solid transparent; }.tree-node:hover, .tree-node.active { border-right-color:var(--node-accent, #2563eb); }
.tree-color-picker { position:relative; display:flex; align-items:center; flex:0 0 22px; margin-right:1px; }.tree-color-btn { width:22px; height:22px; display:grid; place-items:center; padding:0; border:0; border-radius:6px; background:transparent; cursor:pointer; }.tree-color-btn span { width:10px; height:10px; border-radius:50%; box-shadow:0 0 0 1px #cbd5e1; }.tree-color-btn:hover { background:#eef2f7; }.tree-color-menu { top:27px; right:auto; left:-4px; width:190px; padding:8px; }
.section-color-picker { position:relative; }
.section-color-btn { width:27px; height:27px; display:grid; place-items:center; padding:0; border:1px solid #dbe4ef; border-radius:8px; background:#fff; cursor:pointer; box-shadow:0 2px 7px #1e293b0d; }
.section-color-btn span { width:14px; height:14px; border-radius:50%; border:2px solid #fff; box-shadow:0 0 0 1px #cbd5e1; }
.section-color-menu { position:absolute; top:34px; right:0; z-index:40; display:flex; align-items:center; flex-wrap:wrap; gap:6px; width:156px; padding:9px; border:1px solid #e2e8f0; border-radius:11px; background:#fff; box-shadow:0 12px 28px #0f172a20; }
.section-color-swatch { width:21px; height:21px; padding:0; border:2px solid #fff; border-radius:50%; box-shadow:0 0 0 1px #cbd5e1; cursor:pointer; }
.section-color-custom { width:21px; height:21px; display:grid; place-items:center; overflow:hidden; border:1px dashed #94a3b8; border-radius:50%; color:#64748b; cursor:pointer; font-size:15px; }.section-color-custom input { position:absolute; width:1px; height:1px; opacity:0; }
.section-color-reset { width:100%; margin-top:3px; padding:4px; border:0; border-top:1px solid #eef2f7; background:transparent; color:#64748b; cursor:pointer; font-family:inherit; font-size:10px; }
.booking-wizard .text-btn { min-height:30px; padding:0 10px; border-radius:8px; font-size:11px; box-shadow:none; }
.booking-hero { display:flex; align-items:center; gap:11px; padding:16px 20px; color:#fff; background:linear-gradient(135deg,#1e3a8a,#2563eb 55%,#38bdf8); }
.booking-hero h3 { margin:0 0 3px; font-size:16px; color:#fff !important; }.booking-hero p { margin:0; opacity:1; color:#eaf4ff !important; font-size:11px; }.booking-hero p b { color:#fff !important; }.booking-hero .modal-close { color:#fff !important; margin-right:auto; width:28px; height:28px; font-size:19px; line-height:25px; border:1px solid rgba(255,255,255,.65); background:rgba(255,255,255,.12) !important; }.booking-hero .modal-close:hover { background:rgba(255,255,255,.25) !important; }
.booking-disable-btn { border:1px solid rgba(255,255,255,.45); border-radius:7px; padding:5px 9px; color:#fff; background:rgba(127,29,29,.28); cursor:pointer; font-family:inherit; font-size:10px; font-weight:800; }.booking-disable-btn:hover { background:rgba(127,29,29,.5); }
.booking-hero-icon { width:36px; height:36px; display:grid; place-items:center; border-radius:11px; background:rgba(255,255,255,.18); font-size:20px; }
.booking-status-pill { display:inline-block; margin-right:8px; padding:3px 9px; border-radius:20px; background:#fee2e2; color:#b91c1c; font-size:11px; }.booking-status-pill.on { background:#dcfce7; color:#15803d; }
.booking-off-state { margin:28px auto 20px; max-width:420px; text-align:center; }.booking-off-art { width:58px; height:58px; margin:0 auto 12px; display:grid; place-items:center; border-radius:18px; background:#eff6ff; color:#2563eb; font-size:31px; }.booking-off-state h4 { margin:0 0 6px; font-size:15px; color:#1e293b; }.booking-off-state p { color:#64748b; line-height:1.8; margin-bottom:17px; font-size:11px; }
.booking-primary-btn { border:0; border-radius:9px; padding:9px 15px; color:#fff; background:linear-gradient(135deg,#2563eb,#1d4ed8); cursor:pointer; font-size:12px; font-weight:800; box-shadow:0 5px 12px #2563eb2b; }.booking-primary-btn:disabled { opacity:.6; cursor:not-allowed; }
.booking-steps { display:grid; grid-template-columns:repeat(4,1fr); gap:2px; padding:10px 20px 7px; border-bottom:1px solid #e8eef7; }.booking-steps button { border:0; background:transparent; color:#94a3b8; padding:4px; cursor:pointer; }.booking-steps button span { width:25px; height:25px; display:grid; place-items:center; margin:auto; border-radius:50%; background:#f1f5f9; font-size:12px; }.booking-steps button small { display:block; margin-top:4px; font-size:10px; }.booking-steps button.active { color:#2563eb; font-weight:800; }.booking-steps button.active span,.booking-steps button.done span { color:#fff; background:#2563eb; }
.booking-pane { padding:16px 20px 6px; min-height:250px; }.booking-pane-title { display:flex; justify-content:space-between; align-items:start; margin-bottom:14px; }.booking-pane-title h4 { margin:0 0 4px; font-size:14px; color:#1e293b; }.booking-pane-title p { margin:0; color:#64748b; font-size:11px; }.booking-number { display:grid; place-items:center; width:27px; height:27px; border-radius:9px; color:#2563eb; background:#eff6ff; font-weight:900; }
.booking-card-grid { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:10px; }.booking-card-grid label { display:flex; flex-direction:column; gap:5px; color:#475569; font-size:11px; font-weight:700; }.booking-card-grid input,.booking-card-grid select,.schedule-resource select,.availability-card input { min-height:34px; box-sizing:border-box; border:1px solid #dbe4ef; border-radius:8px; padding:7px 9px; background:#fff; font-size:11px; }.booking-card-grid small { color:#94a3b8; font-weight:500; }.booking-toggle { flex-direction:row!important; align-items:center; gap:8px; padding:10px; border:1px solid #e6edf5; border-radius:10px; background:#fbfdff; }.booking-toggle input,.resource-active input { width:16px!important; height:16px!important; min-height:16px!important; margin:0!important; accent-color:#2563eb; }.booking-toggle span { display:flex; flex-direction:column; gap:3px; }.booking-toggle.wide { grid-column:1/-1; }.booking-info-box { margin-top:13px; padding:10px 12px; border-radius:9px; color:#1d4ed8; background:#eff6ff; font-size:11px; }
.booking-online-pane .booking-card-grid { gap:12px; }.booking-online-pane .booking-toggle { min-height:55px; box-sizing:border-box; }.booking-field-card { min-height:79px; box-sizing:border-box; padding:10px 11px; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }.booking-field-card > span { color:#334155; font-size:11px; font-weight:800; }.booking-field-card small { display:block; min-height:25px; margin-top:3px; line-height:1.6; }.booking-field-card input { width:100%; margin-top:5px; }
.booking-resource-cards { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:9px; }.booking-resource-card { padding:11px; border:1px solid #e4ebf4; border-radius:11px; background:#fff; box-shadow:0 3px 10px #1e293b08; }.resource-card-top { display:flex; align-items:center; gap:6px; margin-bottom:8px; }.resource-avatar { width:25px; height:25px; display:grid; place-items:center; border-radius:8px; background:#dbeafe; color:#1d4ed8; font-size:11px; font-weight:900; }.resource-card-top select { flex:1; border:0; font-size:11px; font-weight:800; color:#334155; background:transparent; }.booking-resource-card > select { width:100%; min-height:32px; border:1px solid #dbe4ef; border-radius:8px; padding:7px; font-size:11px; }.resource-remove { border:0; background:transparent; color:#ef4444; cursor:pointer; font-size:10px; }.resource-active { display:block; margin-top:7px; color:#64748b; font-size:10px; }.add-resource-card { min-height:105px; border:1px dashed #93c5fd; border-radius:11px; color:#2563eb; background:#f8fbff; cursor:pointer; font-size:11px; font-weight:800; }
.schedule-resource { margin-bottom:10px; padding:10px; border:1px solid #e4ebf4; border-radius:11px; }.schedule-resource-head { display:flex; justify-content:space-between; align-items:center; margin-bottom:7px; font-size:11px; }.availability-card { display:grid; grid-template-columns:1.1fr 1fr auto 1fr auto; gap:6px; align-items:center; padding:7px; margin-top:6px; border-radius:8px; background:#f8fafc; }.break-list { grid-column:1/-1; display:flex; flex-wrap:wrap; gap:5px; padding-top:3px; }.break-chip { display:flex; align-items:center; gap:3px; padding:4px 5px; border-radius:6px; color:#92400e; background:#fef3c7; font-size:10px; }.break-chip input { min-height:25px; padding:3px; border-color:#fcd34d; }.break-chip button { border:0; background:none; color:#b45309; cursor:pointer; }.break-add { border:0; background:transparent; color:#b45309; cursor:pointer; font-size:10px; }.empty-schedule { margin:6px 0 0; color:#94a3b8; font-size:10px; }
.weekly-schedule-resource { padding:13px; background:#fbfdff; }
.weekly-schedule-resource .schedule-resource-head > div { display:grid; gap:3px; }
.weekly-schedule-resource .schedule-resource-head strong { color:#1e293b; font-size:12px; }
.weekly-schedule-resource .schedule-resource-head small { color:#64748b; font-size:9px; }
.weekly-schedule-list { display:grid; gap:7px; }
.availability-card.weekly-day-card { grid-template-columns:150px 230px minmax(120px,1fr); gap:10px; min-height:48px; margin:0; padding:9px 11px; border:1px solid #e2e8f0; background:#f8fafc; transition:.16s; }
.availability-card.weekly-day-card.active { border-color:#93c5fd; background:#eff6ff; box-shadow:inset -3px 0 0 #2563eb; }
.weekly-day-toggle { display:flex; align-items:center; gap:8px; cursor:pointer; }
.weekly-day-toggle input { position:absolute; opacity:0; pointer-events:none; }
.weekly-day-toggle span { position:relative; width:34px; height:19px; flex:0 0 34px; border-radius:999px; background:#cbd5e1; transition:.16s; }
.weekly-day-toggle span::after { content:""; position:absolute; top:3px; right:3px; width:13px; height:13px; border-radius:50%; background:#fff; box-shadow:0 1px 3px rgba(15,23,42,.25); transition:.16s; }
.weekly-day-toggle input:checked + span { background:#2563eb; }
.weekly-day-toggle input:checked + span::after { transform:translateX(-15px); }
.weekly-day-toggle b { color:#475569; font-size:11px; }
.weekly-day-card.active .weekly-day-toggle b { color:#1d4ed8; }
.weekly-day-times { display:flex; align-items:center; gap:7px; }
.weekly-day-times input { width:96px; direction:ltr; }
.weekly-day-times input:disabled { opacity:.5; background:#e2e8f0; cursor:not-allowed; }
.weekly-day-card .break-list { grid-column:3; padding:0; }
.weekly-day-off { color:#94a3b8; font-size:9px; text-align:right; }
@media(max-width:760px){.availability-card.weekly-day-card{grid-template-columns:1fr}.weekly-day-card .break-list{grid-column:1}.weekly-day-times input{flex:1;width:auto}}
.booking-wizard-footer { display:flex; justify-content:space-between; align-items:center; padding:12px 20px 16px; border-top:1px solid #e8eef7; }.booking-wizard-footer > div { display:flex; gap:6px; }
.booking-settings-grid label, .booking-json-label { display: flex; flex-direction: column; gap: 6px; font-size: 12px; font-weight: 700; color: #475569; }
.booking-settings-grid input, .booking-settings-grid select, .booking-json-label textarea, .booking-resource-row select { border: 1px solid #dbe4ef; border-radius: 10px; padding: 9px; background: #fff; }
.check-label { flex-direction: row !important; align-items: center; gap: 8px !important; padding: 10px; border: 1px solid #e5e7eb; border-radius: 10px; }
.booking-resources { margin-top: 16px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 12px; }
.booking-section-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; }
.booking-resource-row { display: grid; grid-template-columns: 1fr 2fr auto auto; gap: 8px; align-items: center; margin-bottom: 8px; }
.booking-json-label { margin-top: 14px; }
.booking-json-label textarea { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; direction: ltr; text-align: left; }

@media (max-width: 1100px) {
  .inventory-page,
  .inventory-main {
    grid-template-columns: minmax(0, 1fr);
  }

  .inventory-page > *,
  .inventory-main > *,
  .section-panel,
  .table-section,
  .chart-section {
    min-width: 0;
  }

  .inventory-view-switch {
    grid-template-columns: 1fr;
  }

  .inventory-tabs {
    grid-template-columns: 1fr;
  }

  .inventory-tree {
    grid-template-columns: 1fr;
  }

  .inventory-toolbar {
    grid-template-columns: 1fr;
  }

  .inventory-inline-tabs {
    width: max-content;
    box-sizing: border-box;
  }

  .inventory-inline-tabs button {
    flex: 0 0 40px;
  }

  .inventory-save-actions {
    width: 100%;
    box-sizing: border-box;
    flex-wrap: wrap;
  }

  .save-status,
  .save-inventory-btn {
    flex: 1;
  }

  .commission-panel,
  .table-section,
  .chart-section {
    grid-column: 1;
    grid-row: auto;
    position: static;
  }

  .booking-settings-grid { grid-template-columns: 1fr; }
  .booking-resource-row { grid-template-columns: 1fr; }
  .booking-card-grid, .booking-resource-cards { grid-template-columns: 1fr; }
  .availability-card { grid-template-columns: 1fr 1fr; }
  .booking-pane { padding-inline: 16px; }
  .booking-wizard-footer { padding-inline: 16px; }
}

@media (max-width: 700px) {
  .inventory-page {
    gap: 12px;
    padding: 12px;
  }

  .section-panel,
  .table-section,
  .chart-section {
    padding: 12px;
  }

  .inventory-toolbar {
    grid-template-columns: minmax(0, 1fr);
    gap: 10px;
  }

  .inventory-toolbar .inventory-search,
  .inventory-toolbar .inventory-search input {
    min-width: 0;
    width: 100%;
  }

  .inventory-search input {
    font-size: 12px;
  }

  .inventory-save-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .inventory-save-actions button,
  .inventory-save-actions .save-status {
    min-width: 0;
    width: 100%;
    box-sizing: border-box;
    justify-content: center;
  }

  .inventory-save-actions .save-reminder,
  .inventory-save-actions .save-inventory-btn {
    grid-column: 1 / -1;
    white-space: normal;
    text-align: center;
  }

  .panel-head {
    align-items: stretch;
    flex-direction: column;
  }

  .panel-actions {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .panel-actions button {
    min-width: 0;
  }

  .table-section .table-wrap {
    overflow: visible;
    max-height: none;
    min-height: 0;
    border: 0;
  }

  .table-section .table-wrap table,
  .table-section .table-wrap tbody {
    display: block;
    width: 100%;
    min-width: 0;
  }

  .table-section .table-wrap colgroup,
  .table-section .table-wrap thead {
    display: none;
  }

  .table-section .table-wrap tbody tr {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0 12px;
    margin-bottom: 12px;
    padding: 10px 12px;
    border: 1px solid #dfe7f2;
    border-radius: 14px;
    background: #fff;
    box-shadow: 0 5px 16px rgba(15, 23, 42, .05);
  }

  .table-section .table-wrap tbody tr.selected {
    border-color: #93c5fd;
    background: #edf6ff;
  }

  .table-section .table-wrap tbody td {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    align-content: start;
    gap: 6px;
    min-width: 0;
    padding: 9px 0;
    border-bottom: 1px solid #edf2f7;
    text-align: right;
    background: transparent;
  }

  .table-section .table-wrap tbody td::before {
    content: attr(data-label);
    color: #64748b;
    font-size: 10px;
    font-weight: 800;
  }

  .table-section .table-wrap tbody td.mobile-service-name,
  .table-section .table-wrap tbody td.mobile-service-tags,
  .table-section .table-wrap tbody td.mobile-service-actions {
    grid-column: 1 / -1;
  }

  .table-section .table-wrap tbody td.mobile-service-name input,
  .table-section .table-wrap tbody td input:not(.check) {
    min-width: 0;
    text-align: right;
  }

  .table-section .table-wrap tbody td.mobile-service-actions {
    border-bottom: 0;
  }

  .table-section .table-wrap .row-actions {
    justify-content: flex-start;
  }

  .table-section .table-wrap .booking-table-cell {
    min-width: 0;
  }

  .table-section .table-wrap .booking-table-cell span:last-child {
    min-width: 0;
  }

  .table-section .table-wrap .booking-table-cell b,
  .table-section .table-wrap .booking-table-cell small {
    white-space: normal;
  }

  .table-section .table-wrap tbody tr.inventory-empty-row {
    display: block;
  }

  .table-section .table-wrap tbody tr.inventory-empty-row td {
    display: block;
    border: 0;
  }

  .table-section .table-wrap tbody tr.inventory-empty-row td::before {
    content: none;
  }
}

@media (max-width: 420px) {
  .table-section .table-wrap tbody tr {
    grid-template-columns: minmax(0, 1fr);
  }
}

/* قانون عمومی input (عرض ۱۰۰٪ و ارتفاع حداقل ۳۴px) نباید چک‌باکس‌ها را بزرگ کند. */
input[type="checkbox"] {
  width: 16px;
  height: 16px;
  min-height: 0;
  padding: 0;
  margin: 0;
  flex: 0 0 auto;
  accent-color: #2563eb;
  cursor: pointer;
}

.stock-cell label,
.addon-manager-row label:not(.addon-active) {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: #64748b;
  font-size: 11px;
  font-weight: 700;
  white-space: nowrap;
  cursor: pointer;
}

.stock-cell strong {
  font-size: 13px;
}

.stock-cell button {
  display: inline-grid;
  place-items: center;
  font-size: 16px;
  line-height: 1;
}

.inventory-addon-option input {
  width: 17px;
  height: 17px;
  accent-color: #7c3aed;
}

.weekly-day-toggle input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}
/* مدال‌های این صفحه باید روی منوی بالا (z-index: 2147483000) و دکمهٔ منوی کاربری باز شوند. */
.modal-backdrop {
  z-index: 2147483008;
  background: rgba(15, 23, 42, .45);
  backdrop-filter: blur(4px);
}

/* ===== مدال گردش موجودی ===== */
.sm-backdrop { animation: sm-fade .16s ease-out; }
.sm-modal {
  --sm-accent: #2563eb;
  --sm-accent-soft: #eff6ff;
  --sm-accent-ink: #1d4ed8;
  display: flex;
  flex-direction: column;
  width: min(540px, 100%);
  max-height: min(92vh, 760px);
  overflow: hidden;
  border-radius: 20px;
  background: #fff;
  box-shadow: 0 30px 80px rgba(15, 23, 42, .28), 0 0 0 1px rgba(15, 23, 42, .05);
  direction: rtl;
  text-align: right;
  animation: sm-pop .2s cubic-bezier(.2, .9, .3, 1.2);
}
.sm-modal.decrease {
  --sm-accent: #dc2626;
  --sm-accent-soft: #fef2f2;
  --sm-accent-ink: #b91c1c;
}
.sm-head {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 18px 20px 14px;
  border-bottom: 1px solid #eef2f7;
}
.sm-head-icon {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 13px;
  background: #eff6ff;
  color: #2563eb;
}
.sm-head-icon svg { width: 22px; height: 22px; }
.sm-head-text { flex: 1; min-width: 0; }
.sm-head-text h3 { margin: 0; color: #0f172a; font-size: 16px; font-weight: 900; }
.sm-head-text p {
  margin: 3px 0 0;
  overflow: hidden;
  color: #64748b;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.sm-close {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  width: 36px;
  height: 36px;
  border: 0;
  border-radius: 11px;
  background: #f1f5f9;
  color: #64748b;
  cursor: pointer;
  transition: background .15s, color .15s;
}
.sm-close svg { width: 17px; height: 17px; }
.sm-close:hover { background: #fee2e2; color: #dc2626; }

.sm-body {
  display: grid;
  gap: 16px;
  padding: 16px 20px 18px;
  overflow-y: auto;
}

.sm-stock {
  display: grid;
  grid-template-columns: 1fr auto 1fr;
  align-items: stretch;
  gap: 10px;
}
.sm-stock-card {
  display: grid;
  gap: 2px;
  justify-items: center;
  padding: 12px 10px;
  border: 1px solid #e2e8f0;
  border-radius: 14px;
  background: #f8fafc;
  text-align: center;
}
.sm-stock-card span { color: #64748b; font-size: 11px; font-weight: 700; }
.sm-stock-card strong { color: #0f172a; font-size: 26px; font-weight: 900; line-height: 1.3; }
.sm-stock-card strong.stock-low { color: #b45309; }
.sm-stock-card strong.stock-zero { color: #dc2626; }
.sm-stock-card small { color: #94a3b8; font-size: 11px; }
.sm-stock-card.next {
  border-color: color-mix(in srgb, var(--sm-accent) 30%, transparent);
  background: var(--sm-accent-soft);
}
.sm-stock-card.next strong,
.sm-stock-card.next small { color: var(--sm-accent-ink); }
.sm-stock-card.next.empty { border-style: dashed; border-color: #cbd5e1; background: #fff; }
.sm-stock-card.next.empty strong,
.sm-stock-card.next.empty small { color: #94a3b8; }
.sm-stock-card.next.invalid { border-color: #fca5a5; background: #fef2f2; }
.sm-stock-card.next.invalid strong,
.sm-stock-card.next.invalid small { color: #dc2626; }
.sm-stock-arrow { display: grid; place-items: center; color: #94a3b8; }
.sm-stock-arrow svg { width: 22px; height: 22px; }

.sm-direction { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.sm-direction button {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 11px 12px;
  border: 1.5px solid #e2e8f0;
  border-radius: 14px;
  background: #fff;
  color: #334155;
  font-family: inherit;
  text-align: right;
  cursor: pointer;
  transition: border-color .15s, background .15s, box-shadow .15s;
}
.sm-direction button:hover { border-color: #cbd5e1; background: #f8fafc; }
.sm-direction i {
  display: grid;
  flex: 0 0 auto;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  background: #f1f5f9;
  color: #64748b;
  font-size: 19px;
  font-style: normal;
  font-weight: 900;
  line-height: 1;
}
.sm-direction span { display: grid; gap: 1px; min-width: 0; }
.sm-direction b { font-size: 13px; font-weight: 900; }
.sm-direction small { overflow: hidden; color: #94a3b8; font-size: 10.5px; text-overflow: ellipsis; white-space: nowrap; }
.sm-direction button.in.active { border-color: #2563eb; background: #eff6ff; box-shadow: 0 0 0 3px rgba(37, 99, 235, .1); }
.sm-direction button.in.active i { background: #2563eb; color: #fff; }
.sm-direction button.in.active b { color: #1d4ed8; }
.sm-direction button.out.active { border-color: #dc2626; background: #fef2f2; box-shadow: 0 0 0 3px rgba(220, 38, 38, .1); }
.sm-direction button.out.active i { background: #dc2626; color: #fff; }
.sm-direction button.out.active b { color: #b91c1c; }

.sm-fields { display: grid; grid-template-columns: 170px 1fr; gap: 12px; align-items: start; }
.sm-field { display: grid; gap: 6px; }
.sm-field > label { color: #334155; font-size: 12px; font-weight: 800; }
.sm-field > label small { color: #94a3b8; font-weight: 500; }
.sm-qty {
  display: grid;
  grid-template-columns: 38px 1fr 38px;
  align-items: center;
  height: 46px;
  overflow: hidden;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  background: #fff;
  transition: border-color .15s, box-shadow .15s;
}
.sm-qty:focus-within { border-color: var(--sm-accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--sm-accent) 14%, transparent); }
.sm-qty button {
  height: 100%;
  border: 0;
  background: #f8fafc;
  color: #475569;
  font-family: inherit;
  font-size: 19px;
  font-weight: 900;
  cursor: pointer;
}
.sm-qty button:hover:not(:disabled) { background: var(--sm-accent-soft); color: var(--sm-accent-ink); }
.sm-qty button:disabled { color: #cbd5e1; cursor: default; }
.sm-qty input {
  width: 100%;
  min-height: 0;
  height: 100%;
  padding: 0 4px;
  border: 0;
  border-radius: 0;
  background: transparent;
  box-shadow: none !important;
  color: #0f172a;
  font-size: 17px;
  font-weight: 900;
  text-align: center !important;
  direction: ltr !important;
  -moz-appearance: textfield;
}
.sm-qty input::-webkit-outer-spin-button,
.sm-qty input::-webkit-inner-spin-button { margin: 0; -webkit-appearance: none; }
.sm-field textarea {
  width: 100%;
  min-height: 46px;
  max-height: 120px;
  padding: 11px 12px;
  border: 1.5px solid #e2e8f0;
  border-radius: 12px;
  color: #0f172a;
  font-size: 12.5px;
  line-height: 1.7;
  resize: vertical;
  transition: border-color .15s, box-shadow .15s;
}
.sm-field textarea:focus { border-color: var(--sm-accent); outline: 0; box-shadow: 0 0 0 3px color-mix(in srgb, var(--sm-accent) 14%, transparent); }

.sm-history { padding: 12px; border-radius: 14px; background: #f8fafc; }
.sm-history-head { display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px; }
.sm-history-head strong { color: #334155; font-size: 12.5px; font-weight: 900; }
.sm-history-head button {
  padding: 4px 9px;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: #2563eb;
  font-family: inherit;
  font-size: 11.5px;
  font-weight: 800;
  cursor: pointer;
}
.sm-history-head button:hover { background: #eff6ff; }
.sm-history ul { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
.sm-history li {
  display: grid;
  grid-template-columns: 54px 1fr auto;
  align-items: center;
  gap: 10px;
  padding: 8px 10px;
  border-radius: 10px;
  background: #fff;
  box-shadow: 0 1px 0 rgba(15, 23, 42, .04);
  font-size: 11.5px;
}
.sm-history li b {
  padding: 3px 0;
  border-radius: 7px;
  font-size: 12px;
  font-weight: 900;
  text-align: center;
  direction: ltr;
}
.sm-history li.in b { background: #dcfce7; color: #15803d; }
.sm-history li.out b { background: #fee2e2; color: #dc2626; }
.sm-history li span { overflow: hidden; color: #475569; text-overflow: ellipsis; white-space: nowrap; }
.sm-history li time { color: #94a3b8; font-size: 10.5px; white-space: nowrap; }
.sm-history-empty { display: flex; align-items: center; justify-content: center; gap: 8px; margin: 0; padding: 10px; color: #94a3b8; font-size: 12px; }

.sm-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding: 14px 20px;
  border-top: 1px solid #eef2f7;
  background: #fcfdfe;
}
.sm-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  height: 42px;
  padding: 0 18px;
  border: 0;
  border-radius: 12px;
  font-family: inherit;
  font-size: 13px;
  font-weight: 900;
  cursor: pointer;
  transition: background .15s, opacity .15s, transform .1s;
}
.sm-btn:active:not(:disabled) { transform: translateY(1px); }
.sm-btn.ghost { background: #f1f5f9; color: #475569; }
.sm-btn.ghost:hover { background: #e2e8f0; }
.sm-btn.primary { min-width: 168px; background: var(--sm-accent); color: #fff; box-shadow: 0 8px 18px color-mix(in srgb, var(--sm-accent) 28%, transparent); }
.sm-btn.primary:hover:not(:disabled) { background: var(--sm-accent-ink); }
.sm-btn.primary:disabled { opacity: .45; box-shadow: none; cursor: not-allowed; }

.sm-spinner {
  width: 15px;
  height: 15px;
  border: 2px solid #cbd5e1;
  border-top-color: #2563eb;
  border-radius: 50%;
  animation: sm-spin .7s linear infinite;
}
.sm-spinner.light { border-color: rgba(255, 255, 255, .4); border-top-color: #fff; }

@keyframes sm-spin { to { transform: rotate(360deg); } }
@keyframes sm-fade { from { opacity: 0; } }
@keyframes sm-pop { from { opacity: 0; transform: translateY(10px) scale(.97); } }

@media (max-width: 560px) {
  .sm-modal { max-height: 94vh; border-radius: 18px; }
  .sm-head, .sm-body, .sm-actions { padding-right: 14px; padding-left: 14px; }
  .sm-stock-card strong { font-size: 22px; }
  .sm-fields { grid-template-columns: 1fr; }
  .sm-direction small { display: none; }
  .sm-history li { grid-template-columns: 48px 1fr; }
  .sm-history li time { grid-column: 2; }
  .sm-actions .sm-btn { flex: 1; min-width: 0; }
}

</style>

<style>
/* Dark mode for خدمات — unscoped so it always wins over local light rules */
html body.dark .inventory-page,
html #app.dark .inventory-page {
  color: #e8eaed !important;
  background: transparent !important;
}
html body.dark .inventory-page .section-panel,
html body.dark .inventory-page .table-section,
html body.dark .inventory-page .commission-panel,
html body.dark .inventory-page .chart-section,
html body.dark .inventory-page .inventory-toolbar,
html body.dark .inventory-page .table-wrap::-webkit-scrollbar-track,
html body.dark .inventory-page .table-wrap::-webkit-scrollbar-corner,
html #app.dark .inventory-page .table-wrap::-webkit-scrollbar-track,
html #app.dark .inventory-page .table-wrap::-webkit-scrollbar-corner { background: #1a1c22; }
html body.dark .inventory-page .table-wrap::-webkit-scrollbar-thumb,
html #app.dark .inventory-page .table-wrap::-webkit-scrollbar-thumb { background: #5f6673; border-color: #1a1c22; }
html body.dark .inventory-page .table-wrap,
html body.dark .inventory-page .movement-page,
html body.dark .inventory-page .inventory-view-switch,
html #app.dark .inventory-page .section-panel,
html #app.dark .inventory-page .table-section,
html #app.dark .inventory-page .commission-panel,
html #app.dark .inventory-page .chart-section,
html #app.dark .inventory-page .inventory-toolbar,
html #app.dark .inventory-page .table-wrap,
html #app.dark .inventory-page .movement-page,
html #app.dark .inventory-page .inventory-view-switch {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
  box-shadow: 0 12px 28px rgba(0,0,0,.35) !important;
}
html body.dark .inventory-page h3,
html body.dark .inventory-page .panel-head h3,
html body.dark .inventory-page .inventory-structure-head h3,
html #app.dark .inventory-page h3,
html #app.dark .inventory-page .panel-head h3,
html #app.dark .inventory-page .inventory-structure-head h3 {
  color: #f1f3f4 !important;
}
html body.dark .inventory-page p,
html #app.dark .inventory-page p {
  color: #9aa0a6 !important;
}
html body.dark .inventory-page .inventory-tree,
html #app.dark .inventory-page .inventory-tree {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  box-shadow: none !important;
}
html body.dark .inventory-page .tree-photo-btn,
html #app.dark .inventory-page .tree-photo-btn { color:#93c5fd; }
html body.dark .inventory-page .tree-photo-btn.off,
html #app.dark .inventory-page .tree-photo-btn.off { color:#94a3b8; }
html body.dark .inventory-page .row-qty-btn,
html #app.dark .inventory-page .row-qty-btn { border-color:#3a4f6a; background:#1e3a5f; color:#93c5fd; }
html body.dark .inventory-page .row-qty-btn.off,
html #app.dark .inventory-page .row-qty-btn.off { border-color:#3a3f4a; background:#22252d; color:#94a3b8; }
html body.dark .inventory-page .row-qty-btn:hover,
html #app.dark .inventory-page .row-qty-btn:hover { border-color:#4f8cff; background:#1e3a5f; }
html body.dark .inventory-page .tree-photo-btn:hover,
html #app.dark .inventory-page .tree-photo-btn:hover,
html body.dark .inventory-page .tree-commission-btn:hover,
html #app.dark .inventory-page .tree-commission-btn:hover { background:#1e293b; }
html body.dark .inventory-page .tree-commission-btn,
html #app.dark .inventory-page .tree-commission-btn { color:#64748b; }
html body.dark .inventory-page .tree-commission-btn.active,
html #app.dark .inventory-page .tree-commission-btn.active { color:#5eead4; }
html body.dark .inventory-page .tree-bulk-price-btn,
html #app.dark .inventory-page .tree-bulk-price-btn { color:#34d399; }
html body.dark .inventory-page .tree-bulk-price-btn:hover,
html #app.dark .inventory-page .tree-bulk-price-btn:hover { background:#14352a; }
html body.dark .inventory-page .bulk-price-trigger-btn,
html #app.dark .inventory-page .bulk-price-trigger-btn { border-color:#065f46 !important; background:#14352a !important; color:#86efac !important; }
html body.dark .inventory-page .bulk-price-input-wrap,
html #app.dark .inventory-page .bulk-price-input-wrap { background:#121417 !important; border-color:#3a3f4a !important; }
html body.dark .inventory-page .bulk-price-input-wrap input,
html #app.dark .inventory-page .bulk-price-input-wrap input { color:#f1f3f4 !important; -webkit-text-fill-color:#f1f3f4 !important; }
html body.dark .inventory-page .bulk-price-label,
html body.dark .inventory-page .bulk-price-input-label,
html body.dark .inventory-page .bulk-price-check b,
html body.dark .inventory-page .bulk-price-history-head strong,
html body.dark .inventory-page .bulk-price-history-row span,
html #app.dark .inventory-page .bulk-price-label,
html #app.dark .inventory-page .bulk-price-input-label,
html #app.dark .inventory-page .bulk-price-check b,
html #app.dark .inventory-page .bulk-price-history-head strong,
html #app.dark .inventory-page .bulk-price-history-row span { color:#f1f3f4 !important; }
html body.dark .inventory-page .bulk-price-check,
html body.dark .inventory-page .bulk-price-history-list li,
html #app.dark .inventory-page .bulk-price-check,
html #app.dark .inventory-page .bulk-price-history-list li { background:#22252d !important; border-color:#3a3f4a !important; }
html body.dark .inventory-page .bulk-price-check.checked,
html #app.dark .inventory-page .bulk-price-check.checked { background:#1e3a5f !important; border-color:#4f8cff !important; }
html body.dark .inventory-page .bulk-price-preview-box,
html #app.dark .inventory-page .bulk-price-preview-box { background:#1c2536 !important; border-color:#3a4f6a !important; }
html body.dark .inventory-page .bulk-price-preview-head strong,
html #app.dark .inventory-page .bulk-price-preview-head strong { color:#dbeafe !important; }
html body.dark .inventory-page .bulk-price-preview-head span,
html #app.dark .inventory-page .bulk-price-preview-head span { background:#1e3a5f !important; color:#93c5fd !important; }
html body.dark .inventory-page .bulk-price-preview-table,
html body.dark .inventory-page .bulk-price-preview-table td,
html #app.dark .inventory-page .bulk-price-preview-table,
html #app.dark .inventory-page .bulk-price-preview-table td { background:#1a1c22 !important; border-color:#2c3038 !important; color:#e8eaed !important; }
html body.dark .inventory-page .bulk-price-preview-table th,
html #app.dark .inventory-page .bulk-price-preview-table th { background:#22252d !important; border-color:#2c3038 !important; color:#9aa0a6 !important; }
html body.dark .inventory-page .bulk-price-preview-table b,
html body.dark .inventory-page .bulk-price-history-row b,
html #app.dark .inventory-page .bulk-price-preview-table b,
html #app.dark .inventory-page .bulk-price-history-row b { color:#86efac !important; }
html body.dark .inventory-page .bulk-price-confirm-card,
html #app.dark .inventory-page .bulk-price-confirm-card { background:#2c2516 !important; border-color:#785a1c !important; }
html body.dark .inventory-page .bulk-price-confirm-title,
html body.dark .inventory-page .bulk-price-confirm-summary dt,
html #app.dark .inventory-page .bulk-price-confirm-title,
html #app.dark .inventory-page .bulk-price-confirm-summary dt { color:#fcd34d !important; }
html body.dark .inventory-page .bulk-price-confirm-desc,
html #app.dark .inventory-page .bulk-price-confirm-desc { color:#fde68a !important; }
html body.dark .inventory-page .bulk-price-confirm-summary > div,
html #app.dark .inventory-page .bulk-price-confirm-summary > div { background:#1a1c22 !important; border-color:#5c4819 !important; }
html body.dark .inventory-page .bulk-price-confirm-summary dd,
html #app.dark .inventory-page .bulk-price-confirm-summary dd { color:#f1f3f4 !important; }
html body.dark .inventory-page .bulk-price-history,
html #app.dark .inventory-page .bulk-price-history { border-color:#2c3038 !important; }
html body.dark .inventory-page .bulk-price-history-toggle,
html #app.dark .inventory-page .bulk-price-history-toggle { background:#2a2f3a !important; border-color:#3a3f4a !important; color:#93c5fd !important; }

html body.dark .inventory-page .tree-node,
html body.dark .inventory-page .tree-node:hover,
html body.dark .inventory-page .tree-node.active,
html #app.dark .inventory-page .tree-node,
html #app.dark .inventory-page .tree-node:hover,
html #app.dark .inventory-page .tree-node.active {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .inventory-page .tree-node:hover,
html #app.dark .inventory-page .tree-node:hover {
  background: #2a2f3a !important;
}
html body.dark .inventory-page .tree-node.active,
html #app.dark .inventory-page .tree-node.active {
  background: #2f3542 !important;
  border-color: #5b6472 !important;
}
html body.dark .inventory-page .tree-node input,
html body.dark .inventory-page .tree-node:hover input,
html body.dark .inventory-page .tree-node.active input,
html #app.dark .inventory-page .tree-node input,
html #app.dark .inventory-page .tree-node:hover input,
html #app.dark .inventory-page .tree-node.active input {
  background: transparent !important;
  color: #f1f3f4 !important;
  border: 0 !important;
  box-shadow: none !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .inventory-page .tree-count,
html #app.dark .inventory-page .tree-count {
  background: #121417 !important;
  color: #c5cad3 !important;
}
html body.dark .inventory-page .tree-more-btn,
html body.dark .inventory-page .tree-add-btn,
html #app.dark .inventory-page .tree-more-btn,
html #app.dark .inventory-page .tree-add-btn {
  color: #c5cad3 !important;
}
html body.dark .inventory-page .tree-toggle-btn::before,
html #app.dark .inventory-page .tree-toggle-btn::before {
  border-top-color: #9aa0a6 !important;
}
html body.dark .inventory-page .section-color-btn,
html body.dark .inventory-page .section-color-menu,
html body.dark .inventory-page .tree-color-menu,
html #app.dark .inventory-page .section-color-btn,
html #app.dark .inventory-page .section-color-menu,
html #app.dark .inventory-page .tree-color-menu {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .inventory-page .inventory-search input,
html body.dark .inventory-page .inventory-toolbar input,
html body.dark .inventory-page .table-section input,
html body.dark .inventory-page .table-section select,
html body.dark .inventory-page .table-section textarea,
html body.dark .inventory-page td input,
html body.dark .inventory-page td select,
html body.dark .inventory-page .commission-panel input,
html body.dark .inventory-page .commission-panel select,
html #app.dark .inventory-page .inventory-search input,
html #app.dark .inventory-page .inventory-toolbar input,
html #app.dark .inventory-page .table-section input,
html #app.dark .inventory-page .table-section select,
html #app.dark .inventory-page .table-section textarea,
html #app.dark .inventory-page td input,
html #app.dark .inventory-page td select,
html #app.dark .inventory-page .commission-panel input,
html #app.dark .inventory-page .commission-panel select {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
  box-shadow: none !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .inventory-page .service-tags-compact,
html #app.dark .inventory-page .service-tags-compact { background: #22252d !important; border-color: #3a3f4a !important; color: #c7d7fe !important; }
html body.dark .inventory-page .service-tag-selected > span,
html #app.dark .inventory-page .service-tag-selected > span { background: #2a3552 !important; color: #dbe6ff !important; }
html body.dark .inventory-page .service-tag-popover > input,
html #app.dark .inventory-page .service-tag-popover > input { background: #121417 !important; border-color: #3a3f4a !important; color: #e8eaed !important; }
html body.dark .inventory-page .service-tag-options button,
html #app.dark .inventory-page .service-tag-options button { color: #e8eaed !important; }
html body.dark .inventory-page .service-tag-options button:hover,
html #app.dark .inventory-page .service-tag-options button:hover { background: #2a2f3a !important; }
html body.dark .inventory-page .service-tag-popover,
html #app.dark .inventory-page .service-tag-popover {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .inventory-page .commission-chip,
html body.dark .inventory-page .booking-settings-btn,
html body.dark .inventory-page .booking-table-cell,
html body.dark .inventory-page .face-problems-page-btn,
html body.dark .inventory-page .service-tags-page-btn,
html body.dark .inventory-page .inventory-addons-page-btn,
html body.dark .inventory-page .inventory-addons-btn,
html body.dark .inventory-page .icon-btn,
html body.dark .inventory-page .stock-cell button,
html body.dark .inventory-page .row-duplicate,
html body.dark .inventory-page .row-remove,
html #app.dark .inventory-page .commission-chip,
html #app.dark .inventory-page .booking-settings-btn,
html #app.dark .inventory-page .booking-table-cell,
html #app.dark .inventory-page .face-problems-page-btn,
html #app.dark .inventory-page .service-tags-page-btn,
html #app.dark .inventory-page .inventory-addons-page-btn,
html #app.dark .inventory-page .inventory-addons-btn,
html #app.dark .inventory-page .icon-btn,
html #app.dark .inventory-page .stock-cell button,
html #app.dark .inventory-page .row-duplicate,
html #app.dark .inventory-page .row-remove {
  background: #2a2f3a !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .inventory-page .booking-table-cell span,
html body.dark .inventory-page .booking-table-cell b,
html body.dark .inventory-page .booking-table-cell small,
html body.dark .inventory-page .booking-table-icon,
html #app.dark .inventory-page .booking-table-cell span,
html #app.dark .inventory-page .booking-table-cell b,
html #app.dark .inventory-page .booking-table-cell small,
html #app.dark .inventory-page .booking-table-icon {
  color: #f1f3f4 !important;
}
html body.dark .inventory-page .booking-table-cell:hover,
html #app.dark .inventory-page .booking-table-cell:hover {
  background: #3a3f4a !important;
  border-color: #5b6472 !important;
  color: #fff !important;
}
html body.dark .inventory-page .booking-table-cell.enabled,
html body.dark .inventory-page .booking-table-cell.enabled:hover,
html #app.dark .inventory-page .booking-table-cell.enabled,
html #app.dark .inventory-page .booking-table-cell.enabled:hover {
  background: #14532d !important;
  border-color: #166534 !important;
  color: #bbf7d0 !important;
}
html body.dark .inventory-page .inventory-structure-head,
html #app.dark .inventory-page .inventory-structure-head {
  border-bottom-color: #2c3038 !important;
}
html body.dark .inventory-page .structure-expand-all-btn,
html #app.dark .inventory-page .structure-expand-all-btn {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .inventory-page .structure-expand-all-btn:hover:not(:disabled),
html #app.dark .inventory-page .structure-expand-all-btn:hover:not(:disabled) {
  background: #1e293b !important;
  border-color: #3b82f6 !important;
  color: #93c5fd !important;
}
html body.dark .inventory-page .inventory-addons-parent,
html #app.dark .inventory-page .inventory-addons-parent {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
}
html body.dark .inventory-page .commission-chip small,
html #app.dark .inventory-page .commission-chip small { color: #9aa0a6 !important; }
html body.dark .inventory-page .commission-chip strong,
html body.dark .inventory-page .booking-settings-btn b,
html body.dark .inventory-page .booking-settings-btn small,
html #app.dark .inventory-page .commission-chip strong,
html #app.dark .inventory-page .booking-settings-btn b,
html #app.dark .inventory-page .booking-settings-btn small {
  color: #f1f3f4 !important;
}
html body.dark .inventory-page .commission-delete,
html body.dark .inventory-page .commission-item button.commission-delete,
html #app.dark .inventory-page .commission-delete,
html #app.dark .inventory-page .commission-item button.commission-delete {
  background: #3f1d1d !important;
  color: #fecaca !important;
}
html body.dark .inventory-page .commission-item,
html body.dark .inventory-page .commission-item.is-global,
html #app.dark .inventory-page .commission-item,
html #app.dark .inventory-page .commission-item.is-global {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .inventory-page .commission-item strong,
html #app.dark .inventory-page .commission-item strong { color: #f1f3f4 !important; }
html body.dark .inventory-page .bulk-commission-bar,
html #app.dark .inventory-page .bulk-commission-bar {
  background: #22252d !important;
  border-color: #2c3038 !important;
}
html body.dark .inventory-page table th,
html #app.dark .inventory-page table th {
  background: #22252d !important;
  color: #c5cad3 !important;
  border-color: #2c3038 !important;
}
html body.dark .inventory-page table td,
html #app.dark .inventory-page table td {
  background: #1a1c22 !important;
  color: #e8eaed !important;
  border-color: #2c3038 !important;
}
html body.dark .inventory-page .inventory-branch-message,
html #app.dark .inventory-page .inventory-branch-message {
  background: #22252d !important;
  border-color: #2c3038 !important;
  color: #9aa0a6 !important;
}
html body.dark .inventory-page .inventory-inline-tabs,
html #app.dark .inventory-page .inventory-inline-tabs {
  background: #121417 !important;
  border-color: #2c3038 !important;
}
html body.dark .inventory-page .inventory-inline-tabs button,
html #app.dark .inventory-page .inventory-inline-tabs button {
  color: #c5cad3 !important;
}
html body.dark .inventory-page .search-icon,
html body.dark .inventory-page .search-result-count,
html #app.dark .inventory-page .search-icon,
html #app.dark .inventory-page .search-result-count {
  color: #9aa0a6 !important;
}
html body.dark .inventory-page .commission-modal,
html body.dark .inventory-page .modal-head,
html body.dark .sm-modal,
html body.dark .booking-hero,
html body.dark .booking-pane,
html body.dark .booking-off-state,
html #app.dark .inventory-page .commission-modal,
html #app.dark .inventory-page .modal-head,
html #app.dark .sm-modal,
html #app.dark .booking-hero,
html #app.dark .booking-pane,
html #app.dark .booking-off-state {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
  color: #e8eaed !important;
}
html body.dark .sm-modal,
html #app.dark .sm-modal {
  --sm-accent: #4f8cff;
  --sm-accent-soft: #1e3a5f;
  --sm-accent-ink: #dbeafe;
}
html body.dark .sm-modal.decrease,
html #app.dark .sm-modal.decrease {
  --sm-accent: #f87171;
  --sm-accent-soft: #3a2426;
  --sm-accent-ink: #fecaca;
}
html body.dark .sm-head,
html body.dark .sm-actions,
html #app.dark .sm-head,
html #app.dark .sm-actions {
  background: #1a1c22 !important;
  border-color: #2c3038 !important;
}
html body.dark .sm-head-text h3,
html #app.dark .sm-head-text h3 { color: #f1f3f4 !important; }
html body.dark .sm-head-text p,
html body.dark .sm-stock-arrow,
html #app.dark .sm-head-text p,
html #app.dark .sm-stock-arrow { color: #9aa0a6 !important; }
html body.dark .sm-head-icon,
html #app.dark .sm-head-icon {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .sm-close,
html body.dark .sm-btn.ghost,
html #app.dark .sm-close,
html #app.dark .sm-btn.ghost {
  background: #2a2f3a !important;
  color: #e8eaed !important;
}
html body.dark .sm-stock-card,
html body.dark .sm-stock-card.next,
html body.dark .sm-stock-card.next.empty,
html #app.dark .sm-stock-card,
html #app.dark .sm-stock-card.next,
html #app.dark .sm-stock-card.next.empty {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .sm-stock-card span,
html body.dark .sm-stock-card small,
html #app.dark .sm-stock-card span,
html #app.dark .sm-stock-card small { color: #9aa0a6 !important; }
html body.dark .sm-stock-card strong,
html #app.dark .sm-stock-card strong { color: #f1f3f4 !important; }
html body.dark .sm-stock-card.next strong,
html body.dark .sm-stock-card.next small,
html #app.dark .sm-stock-card.next strong,
html #app.dark .sm-stock-card.next small { color: #dbeafe !important; }
html body.dark .sm-direction button,
html #app.dark .sm-direction button {
  background: #22252d !important;
  border-color: #3a3f4a !important;
  color: #e8eaed !important;
  box-shadow: none !important;
}
html body.dark .sm-direction i,
html #app.dark .sm-direction i {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}
html body.dark .sm-direction b,
html #app.dark .sm-direction b { color: #e8eaed !important; }
html body.dark .sm-direction small,
html #app.dark .sm-direction small { color: #9aa0a6 !important; }
html body.dark .sm-direction button.in.active,
html #app.dark .sm-direction button.in.active {
  background: #1e3a5f !important;
  border-color: #4f8cff !important;
  box-shadow: 0 0 0 3px rgba(79, 140, 255, .18) !important;
}
html body.dark .sm-direction button.in.active i,
html #app.dark .sm-direction button.in.active i { background: #4f8cff !important; color: #fff !important; }
html body.dark .sm-direction button.in.active b,
html #app.dark .sm-direction button.in.active b { color: #dbeafe !important; }
html body.dark .sm-direction button.out.active,
html #app.dark .sm-direction button.out.active {
  background: #3a2426 !important;
  border-color: #f87171 !important;
}
html body.dark .sm-direction button.out.active i,
html #app.dark .sm-direction button.out.active i { background: #dc2626 !important; color: #fff !important; }
html body.dark .sm-direction button.out.active b,
html #app.dark .sm-direction button.out.active b { color: #fecaca !important; }
html body.dark .sm-field > label,
html #app.dark .sm-field > label { color: #e8eaed !important; }
html body.dark .sm-field > label small,
html #app.dark .sm-field > label small { color: #9aa0a6 !important; }
html body.dark .sm-qty,
html body.dark .sm-field textarea,
html #app.dark .sm-qty,
html #app.dark .sm-field textarea {
  background: #121417 !important;
  border-color: #3a3f4a !important;
  color: #f1f3f4 !important;
}
html body.dark .sm-qty button,
html #app.dark .sm-qty button {
  background: #22252d !important;
  color: #e8eaed !important;
}
html body.dark .sm-qty button:disabled,
html #app.dark .sm-qty button:disabled { color: #5b6472 !important; }
html body.dark .sm-qty input,
html #app.dark .sm-qty input {
  background: transparent !important;
  color: #f1f3f4 !important;
  -webkit-text-fill-color: #f1f3f4 !important;
}
html body.dark .sm-history,
html #app.dark .sm-history { background: #22252d !important; }
html body.dark .sm-history-head strong,
html body.dark .sm-history li span,
html #app.dark .sm-history-head strong,
html #app.dark .sm-history li span { color: #e8eaed !important; }
html body.dark .sm-history li,
html #app.dark .sm-history li {
  background: #1a1c22 !important;
  box-shadow: none !important;
}
html body.dark .sm-history li time,
html body.dark .sm-history-empty,
html #app.dark .sm-history li time,
html #app.dark .sm-history-empty { color: #9aa0a6 !important; }
html body.dark .sm-history li.in b,
html #app.dark .sm-history li.in b { background: #14352a !important; color: #86efac !important; }
html body.dark .sm-history li.out b,
html #app.dark .sm-history li.out b { background: #3a2426 !important; color: #fca5a5 !important; }
html body.dark .sm-btn.primary,
html #app.dark .sm-btn.primary {
  background: var(--sm-accent) !important;
  color: #fff !important;
}
html body.dark .inventory-page .bar-row,
html #app.dark .inventory-page .bar-row {
  background: #22252d !important;
  border-color: #3a3f4a !important;
}
html body.dark .inventory-page .bar-label,
html #app.dark .inventory-page .bar-label {
  color: #e8eaed !important;
}
html body.dark .inventory-page .bar-wrapper,
html #app.dark .inventory-page .bar-wrapper {
  background: #121417 !important;
}
html body.dark .inventory-page .save-status,
html #app.dark .inventory-page .save-status {
  background: #2a2f3a !important;
  color: #c5cad3 !important;
}
html body.dark .inventory-page .save-status.saved,
html #app.dark .inventory-page .save-status.saved {
  background: #14352a !important;
  color: #86efac !important;
}
html body.dark .inventory-page .save-status.dirty,
html body.dark .inventory-page .save-status.error,
html #app.dark .inventory-page .save-status.dirty,
html #app.dark .inventory-page .save-status.error {
  background: #3a2a14 !important;
  color: #fdba74 !important;
}
html body.dark .inventory-page .save-status.saving,
html #app.dark .inventory-page .save-status.saving {
  background: #1e3a5f !important;
  color: #93c5fd !important;
}
html body.dark .inventory-page .low-stock-toggle:hover,
html body.dark .inventory-page .low-stock-toggle.active,
html #app.dark .inventory-page .low-stock-toggle:hover,
html #app.dark .inventory-page .low-stock-toggle.active {
  background: #3a3420 !important;
  color: #facc15 !important;
}
.care-col{width:150px}
.care-cell .care-select{width:100%;min-width:0;height:34px;padding:0 8px;border:1px solid #ddd6fe;border-radius:8px;background:#faf5ff;color:#5b21b6;font:inherit;font-size:11.5px;font-weight:800;text-overflow:ellipsis}
.care-cell .care-select.empty{border-color:#e2e8f0;background:#fff;color:#94a3b8;font-weight:600}
html body.dark .care-cell .care-select,html #app.dark .care-cell .care-select{background:#2a2340;border-color:#4c3d78;color:#d8ccff}
html body.dark .care-cell .care-select.empty,html #app.dark .care-cell .care-select.empty{background:transparent;border-color:#3a3f4b;color:#8b93a1}
.table-hscroll-float{position:fixed;bottom:0;z-index:60;height:16px;overflow-x:auto;overflow-y:hidden;background:rgba(238,242,247,.96);border:1px solid #dbe4ef;border-bottom:0;border-radius:8px 8px 0 0;box-shadow:0 -6px 16px rgba(15,23,42,.08)}
.table-hscroll-float>div{height:1px}
.table-hscroll-float::-webkit-scrollbar{height:14px}
.table-hscroll-float::-webkit-scrollbar-track{background:#eef2f7;border-radius:999px}
.table-hscroll-float::-webkit-scrollbar-thumb{background:#94a3b8;border:3px solid #eef2f7;border-radius:999px}
.table-hscroll-float::-webkit-scrollbar-thumb:hover{background:#64748b}
html body.dark .table-hscroll-float,html #app.dark .table-hscroll-float{background:rgba(17,24,39,.96);border-color:#334155}
html body.dark .table-hscroll-float::-webkit-scrollbar-track,html #app.dark .table-hscroll-float::-webkit-scrollbar-track{background:#1f2937}
html body.dark .table-hscroll-float::-webkit-scrollbar-thumb,html #app.dark .table-hscroll-float::-webkit-scrollbar-thumb{background:#64748b;border-color:#1f2937}
</style>

