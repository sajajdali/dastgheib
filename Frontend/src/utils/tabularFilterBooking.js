/**
 * Helpers for tabular appointment registration when table/booking filters are active:
 * 1. Resolve active filter defaults (section, subsection, doctor/operator) cleanly.
 * 2. Apply defaults onto a brand-new row without overwriting user-entered values.
 * 3. Revert only untouched auto-applied defaults if the user clears the name before save.
 * 4. Match rows against a root-section filter using both serviceTypes and service lines.
 */

export function resolveActiveTableFilterDefaults({
  bookingRootSectionFilter = '',
  bookingServiceFilter = '',
  bookingResourceFilter = '',
  bookingResourceOptions = [],
  selectedServiceSections = [],
  selectedServiceSubsections = [],
  selectedServiceDoctors = [],
  selectedServiceConsultants = [],
  doctors = [],
  staff = [],
  rootSectionIdFor = () => '',
} = {}) {
  const topSubsectionId = String(bookingServiceFilter || '').trim();
  const topRootSectionId = String(bookingRootSectionFilter || '').trim();
  const columnSubsectionId = !topSubsectionId && Array.isArray(selectedServiceSubsections) && selectedServiceSubsections.length === 1
    ? String(selectedServiceSubsections[0] || '').trim()
    : '';
  const columnRootSectionId = !topRootSectionId && Array.isArray(selectedServiceSections) && selectedServiceSections.length === 1
    ? String(selectedServiceSections[0] || '').trim()
    : '';

  const subsectionId = topSubsectionId || columnSubsectionId;
  const derivedRootFromSubsection = subsectionId
    ? String(rootSectionIdFor(subsectionId) || '').trim()
    : '';
  const rootSectionId = derivedRootFromSubsection || topRootSectionId || columnRootSectionId || subsectionId || '';

  let doctorName = '';
  let consultantName = '';

  const resourceFilter = String(bookingResourceFilter || '').trim();
  if (resourceFilter) {
    const [resourceType, resourceId] = resourceFilter.split(':');
    const selectedResource = (Array.isArray(bookingResourceOptions) ? bookingResourceOptions : [])
      .find(option => option?.value === resourceFilter);

    if (resourceType === 'doctor' && resourceId) {
      doctorName = String(
        selectedResource?.name
        || (Array.isArray(doctors) ? doctors : []).find(item => Number(item?.id) === Number(resourceId))?.name
        || ''
      ).trim();
    } else if (resourceType && resourceId) {
      consultantName = String(
        selectedResource?.name
        || (Array.isArray(staff) ? staff : []).find(item => Number(item?.id) === Number(resourceId))?.name
        || ''
      ).trim();
    }
  } else {
    if (Array.isArray(selectedServiceDoctors) && selectedServiceDoctors.length === 1) {
      doctorName = String(selectedServiceDoctors[0] || '').trim();
    }
    if (Array.isArray(selectedServiceConsultants) && selectedServiceConsultants.length === 1) {
      consultantName = String(selectedServiceConsultants[0] || '').trim();
    }
  }

  return {
    rootSectionId,
    subsectionId,
    doctorName,
    consultantName,
  };
}

function defaultEmptyServiceLine() {
  return {
    name: '',
    sectionId: '',
    rootSectionId: '',
    cc: '',
    doctor: '',
    consultant: '',
    discount: '',
    _lastSavedCc: 0,
    addons: [],
  };
}

export function applyFilterDefaultsToNewTableRow(
  row,
  defaults = {},
  { createEmptyServiceLine = defaultEmptyServiceLine } = {}
) {
  if (!row || row.appointmentId) return null;

  const rootSectionId = String(defaults.rootSectionId || '').trim();
  const subsectionId = String(defaults.subsectionId || '').trim();
  const doctorName = String(defaults.doctorName || '').trim();
  const consultantName = String(defaults.consultantName || '').trim();

  if (!rootSectionId && !subsectionId && !doctorName && !consultantName) {
    return null;
  }

  if (!Array.isArray(row.services) || !row.services.length) {
    row.services = [createEmptyServiceLine()];
  }
  const firstService = row.services[0];
  const applied = {};

  const hasExistingServiceTypes = Array.isArray(row.serviceTypes)
    && row.serviceTypes.some(id => String(id || '').trim() !== '');
  const hasExistingServiceRoot = row.services.some(
    service => String(service?.rootSectionId || service?.root_section_id || '').trim() !== ''
  );
  const hasExistingServiceSection = row.services.some(
    service => String(service?.sectionId || service?.section_id || '').trim() !== ''
  );
  const hasExistingServiceName = row.services.some(
    service => String(service?.name || '').trim() !== ''
  );

  if ((rootSectionId || subsectionId) && !hasExistingServiceTypes && !hasExistingServiceRoot && !hasExistingServiceSection && !hasExistingServiceName) {
    const resolvedRoot = rootSectionId || subsectionId;
    row.serviceTypes = [resolvedRoot];
    applied.serviceTypes = [resolvedRoot];
    firstService.rootSectionId = resolvedRoot;
    applied.serviceRootSectionId = resolvedRoot;
    if (subsectionId) {
      firstService.sectionId = subsectionId;
      applied.serviceSectionId = subsectionId;
    }
  }

  if (doctorName) {
    const hasExistingRowDoctor = String(row.doctor || '').trim() !== '';
    const hasExistingServiceDoctor = row.services.some(
      service => String(service?.doctor || '').trim() !== ''
    );
    if (!hasExistingRowDoctor && !hasExistingServiceDoctor) {
      row.doctor = doctorName;
      applied.doctor = doctorName;
      firstService.doctor = doctorName;
      applied.serviceDoctor = doctorName;
    }
  }

  if (consultantName) {
    const hasExistingRowConsultant = String(row.consultant || '').trim() !== '';
    const hasExistingServiceConsultant = row.services.some(
      service => String(service?.consultant || '').trim() !== ''
    );
    if (!hasExistingRowConsultant && !hasExistingServiceConsultant) {
      row.consultant = consultantName;
      applied.consultant = consultantName;
      firstService.consultant = consultantName;
      applied.serviceConsultant = consultantName;
    }
  }

  return Object.keys(applied).length ? applied : null;
}

export function revertAutoAppliedTableRowDefaults(row, applied) {
  if (!row || row.appointmentId || !applied || typeof applied !== 'object') return false;

  let reverted = false;
  const firstService = Array.isArray(row.services) ? row.services[0] : null;
  const serviceHasUserDetail = Boolean(
    firstService && (
      String(firstService.name || '').trim() !== ''
      || Number(firstService.cc || 0) > 0
      || (Array.isArray(firstService.addons) && firstService.addons.some(
        addon => String(addon?.name || '').trim() !== '' || Number(addon?.cc || 0) > 0
      ))
    )
  );

  if (applied.serviceDoctor && firstService && !serviceHasUserDetail && String(firstService.doctor || '') === String(applied.serviceDoctor)) {
    firstService.doctor = '';
    reverted = true;
  }
  if (applied.doctor && String(row.doctor || '') === String(applied.doctor)) {
    const anyOtherDoctor = (row.services || []).some(service => String(service?.doctor || '').trim() !== '');
    if (!anyOtherDoctor) {
      row.doctor = '';
      reverted = true;
    }
  }

  if (applied.serviceConsultant && firstService && !serviceHasUserDetail && String(firstService.consultant || '') === String(applied.serviceConsultant)) {
    firstService.consultant = '';
    reverted = true;
  }
  if (applied.consultant && String(row.consultant || '') === String(applied.consultant)) {
    const anyOtherConsultant = (row.services || []).some(service => String(service?.consultant || '').trim() !== '');
    if (!anyOtherConsultant) {
      row.consultant = '';
      reverted = true;
    }
  }

  if (applied.serviceSectionId && firstService && !serviceHasUserDetail && String(firstService.sectionId || '') === String(applied.serviceSectionId)) {
    firstService.sectionId = '';
    reverted = true;
  }

  if (
    applied.serviceRootSectionId
    && firstService
    && !serviceHasUserDetail
    && !String(firstService.sectionId || '').trim()
    && String(firstService.rootSectionId || '') === String(applied.serviceRootSectionId)
  ) {
    firstService.rootSectionId = '';
    reverted = true;
  }

  if (
    Array.isArray(applied.serviceTypes)
    && applied.serviceTypes.length
    && Array.isArray(row.serviceTypes)
    && row.serviceTypes.length === applied.serviceTypes.length
    && row.serviceTypes.every((value, idx) => String(value) === String(applied.serviceTypes[idx]))
    && !serviceHasUserDetail
    && !(row.services || []).some(service =>
      String(service?.rootSectionId || service?.root_section_id || '').trim() !== ''
      || String(service?.sectionId || service?.section_id || '').trim() !== ''
      || String(service?.name || '').trim() !== ''
    )
  ) {
    row.serviceTypes = [];
    reverted = true;
  }

  return reverted;
}

export function rowMatchesRootSectionFilter(
  row,
  targetRootSectionId,
  {
    normalizeServiceSectionIds = values => (Array.isArray(values) ? values.map(String) : []),
    rootSectionIdFor = () => '',
    sectionIdForService = () => '',
  } = {}
) {
  const target = String(targetRootSectionId || '').trim();
  if (!target) return true;
  if (!row) return false;

  const rowRoots = normalizeServiceSectionIds(row.serviceTypes).map(String);
  if (rowRoots.includes(target)) return true;

  const services = Array.isArray(row.services) ? row.services : [];
  return services.some(service => {
    const explicitRoot = String(service?.rootSectionId || service?.root_section_id || '').trim();
    if (explicitRoot && explicitRoot === target) return true;
    const sectionId = service?.sectionId || service?.section_id || sectionIdForService(service?.name, row);
    const resolvedRoot = String(rootSectionIdFor(sectionId) || sectionId || '').trim();
    return Boolean(resolvedRoot) && resolvedRoot === target;
  });
}
