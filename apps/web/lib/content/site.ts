import type { PhotoKey } from "@/lib/images"

/*
 * Copy for the coded corporate pages (home, about, our approach, partnerships, contact).
 * Service copy lives in the CMS (Website Management → Services).
 *
 * Rules (Sprint 2 §5, §28 and docs/content/CONTENT_GUIDELINES.md): British English; no client
 * names, statistics, staff numbers, offices, certifications, awards or guarantees; target sectors
 * are described as intended audiences, not past experience; mission, vision and values are
 * proposed commitments.
 */

export const positioning = {
  line: "Technology Consulting & Engineering",
  tagline: "Engineering Technology. Delivering Impact.",
  heroTitle: "Technology that solves complex challenges.",
  heroIntro:
    "We design, build, secure and operate digital solutions that help organisations modernise their operations, improve service delivery and achieve sustainable growth.",
}

export const deliveryStages = [
  { title: "Discovery and requirements", text: "Understand the organisation, its users, constraints and the outcome that matters." },
  { title: "Architecture and planning", text: "Agree scope, technical design, risks and a delivery plan that can be checked against." },
  { title: "Design and engineering", text: "Build in short, reviewable increments with automated testing from the start." },
  { title: "Testing and quality assurance", text: "Functional, accessibility, security and performance checks proportionate to the risk." },
  { title: "Deployment and implementation", text: "Repeatable releases, operational documentation and a planned handover." },
  { title: "Support and optimisation", text: "Maintain, monitor and improve the system once people depend on it." },
]

/** Intended sectors. Phrased as what the work is designed for, not claimed experience. */
export const sectors = [
  { slug: "government-public-sector", title: "Government and public sector", text: "Accessible digital services, case management and legacy modernisation for public bodies and local authorities." },
  { slug: "international-development", title: "International development and NGOs", text: "Programme systems, data collection and reporting tools that work across locations and connectivity conditions." },
  { slug: "financial-services", title: "Financial services", text: "Secure applications, integrations and automation where auditability and data protection matter." },
  { slug: "education", title: "Education", text: "Platforms and integrations for universities, colleges and training providers." },
  { slug: "healthcare", title: "Healthcare and social impact", text: "Systems that handle sensitive information carefully and support frontline teams." },
  { slug: "retail-commerce", title: "Retail and commerce", text: "Commerce platforms, integrations and operational tooling." },
  { slug: "transport-logistics", title: "Transport and logistics", text: "Operational systems, tracking and data pipelines for organisations that move people and goods." },
]

export const engineeringPrinciples = [
  { title: "Secure development practices", text: "Threat modelling, code review and dependency checks are part of the work, not an afterthought." },
  { title: "Maintainable architecture", text: "Clear boundaries and conventional technology, so systems can be understood and changed safely." },
  { title: "Appropriate access controls", text: "Least privilege, multi-factor authentication and audit trails where they are needed." },
  { title: "Quality assurance", text: "Automated tests and review at every stage, scaled to the risk of the change." },
  { title: "Infrastructure resilience", text: "Monitoring, backups and recovery procedures that are tested rather than assumed." },
  { title: "Documentation and handover", text: "Architecture decisions, runbooks and documentation your team can use without us." },
]

export const collaborationModels = [
  { title: "Technical subcontracting", text: "Specialist engineering delivered under a prime contractor's governance and standards." },
  { title: "Project-based engineering support", text: "A defined piece of work within a larger programme, with clear interfaces and acceptance criteria." },
  { title: "Specialist technology implementation", text: "Cloud, security, integration or data expertise applied to a specific part of a solution." },
  { title: "Software delivery partnerships", text: "Joint delivery where each organisation contributes complementary capabilities." },
  { title: "Cloud and infrastructure support", text: "Building and operating the environments that partner-delivered systems run on." },
  { title: "Consortium participation", text: "Contributing engineering capability to bids and consortium proposals, where appropriate." },
  { title: "Ongoing technical collaboration", text: "Continued support and improvement after a shared project goes live." },
]

export const governance = [
  { title: "Communication", text: "Named contacts, an agreed rhythm of updates and demonstrations of working software rather than status reports alone." },
  { title: "Project governance", text: "Clear roles, decision points and acceptance criteria agreed before work starts." },
  { title: "Change management", text: "Changes to scope are discussed openly, with their effect on time and cost made explicit before they are agreed." },
  { title: "Risk management", text: "Risks and dependencies are recorded, reviewed regularly and raised early." },
  { title: "Documentation", text: "Decisions, designs and operational knowledge are written down as the work progresses." },
  { title: "Client collaboration", text: "Your people are involved throughout, so knowledge stays with your organisation." },
]

export const approachStages: Array<{ id: string; title: string; summary: string; points: string[]; photo?: PhotoKey }> = [
  {
    id: "discovery", title: "Discovery",
    summary: "Understand organisational needs, constraints, stakeholders and the outcomes that matter before choosing technology.",
    points: ["Stakeholder and user conversations", "Review of current processes, systems and data", "Constraints: budget, timing, regulation, skills", "A shared definition of success"],
  },
  {
    id: "planning", title: "Planning and architecture",
    summary: "Define requirements, technical architecture, risks, delivery scope and an implementation strategy that can be checked against.",
    points: ["Prioritised requirements and scope", "Architecture and technology decisions, recorded with their reasons", "Risk and dependency log", "Delivery plan with milestones"],
  },
  {
    id: "engineering", title: "Design and engineering",
    summary: "Build the solution in short increments using appropriate technologies and maintainable development practices.",
    points: ["Regular demonstrations of working software", "Code review and automated testing", "Security considered in design and code", "Continuous integration from the first week"],
    photo: "code",
  },
  {
    id: "quality", title: "Quality assurance",
    summary: "Carry out functional testing, accessibility testing, security reviews and performance evaluation as appropriate to the system and its risks.",
    points: ["Automated and exploratory testing", "Accessibility testing against WCAG 2.2", "Security review of code and configuration", "Performance testing where load matters"],
  },
  {
    id: "deployment", title: "Deployment",
    summary: "Prepare release processes, operational documentation, deployment configuration and handover.",
    points: ["Repeatable, automated deployments", "Monitoring and alerting in place before go-live", "Runbooks and operational documentation", "Handover and knowledge transfer"],
    photo: "infrastructure",
  },
  {
    id: "support", title: "Continuous support",
    summary: "Support maintenance, monitoring, improvement and future development once people depend on the system.",
    points: ["Agreed support arrangements", "Security updates and dependency upgrades", "Measured improvements based on use", "Planning for the next stage"],
  },
]

export const values = [
  { title: "Integrity", text: "We say what we can and cannot do, and we do what we agree." },
  { title: "Engineering excellence", text: "We take pride in work that is well designed, tested and documented." },
  { title: "Accountability", text: "We own our decisions and their consequences, including mistakes." },
  { title: "Collaboration", text: "We work with your people, not around them." },
  { title: "Continuous improvement", text: "We review how we work and change it when it can be better." },
]

export const philosophy = [
  { title: "Understand the problem before selecting technology", text: "The right solution depends on the organisation, its people and its constraints, not on the latest tool." },
  { title: "Build maintainable solutions", text: "Software is used for years. We design it to be understood, changed and supported." },
  { title: "Prioritise security", text: "Security is part of design, code and operations from the start." },
  { title: "Deliver measurable value where measurement is available", text: "We agree how success will be judged and report against it honestly." },
  { title: "Support technology beyond initial deployment", text: "Go-live is the start of a system's useful life, not the end of the work." },
]

export const enquiryCategories = [
  { value: "general", label: "General enquiry" },
  { value: "software-engineering", label: "Software engineering" },
  { value: "mobile-app-development", label: "Mobile application development" },
  { value: "cloud-devops", label: "Cloud engineering and DevOps" },
  { value: "cybersecurity", label: "Cybersecurity" },
  { value: "ai-data", label: "AI and data solutions" },
  { value: "digital-transformation", label: "Digital transformation" },
  { value: "managed-services", label: "Managed technical services" },
  { value: "procurement", label: "Procurement" },
  { value: "partnership", label: "Partnership opportunities" },
] as const

export type EnquiryCategory = (typeof enquiryCategories)[number]["value"]

export const budgetOptions = [
  { value: "not_determined", label: "Not yet determined" },
  { value: "under_5k", label: "Under £5,000" },
  { value: "5k_15k", label: "£5,000–£15,000" },
  { value: "15k_50k", label: "£15,000–£50,000" },
  { value: "50k_100k", label: "£50,000–£100,000" },
  { value: "100k_plus", label: "£100,000 or more" },
  { value: "prefer_to_discuss", label: "Prefer to discuss" },
] as const

/** Presentation per service (default photograph and composition). Copy comes from the CMS. */
export const servicePresentation: Record<string, { photo: PhotoKey; variant: "split" | "band" | "editorial" }> = {
  "software-engineering": { photo: "code", variant: "split" },
  "mobile-app-development": { photo: "mobile", variant: "editorial" },
  "cloud-devops": { photo: "dataCentre", variant: "band" },
  cybersecurity: { photo: "security", variant: "editorial" },
  "ai-data": { photo: "dataAnalysis", variant: "split" },
  "digital-transformation": { photo: "transformation", variant: "band" },
  "managed-services": { photo: "infrastructure", variant: "editorial" },
}

/**
 * Default photograph per industry page (Sprint 3). Sector-specific licensed photography is an
 * outstanding item: an image chosen in Website Management → Industries replaces these. The
 * photos are generic licensed stock and never imply a client, office or engagement.
 */
export const industryPresentation: Record<string, PhotoKey> = {
  "government-public-sector": "transformation",
  "international-development": "remote",
  "financial-services": "security",
  education: "collaboration",
  healthcare: "consultation",
  "retail-commerce": "dataAnalysis",
  "transport-logistics": "mobile",
}

export function isEnquiryCategory(v: unknown): v is EnquiryCategory {
  return typeof v === "string" && enquiryCategories.some((c) => c.value === v)
}
