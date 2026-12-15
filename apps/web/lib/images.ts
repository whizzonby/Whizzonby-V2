/**
 * Licensed photography used on the public site. This is the single source for image
 * metadata and is mirrored in docs/design/ASSET_REGISTER.md.
 *
 * All images are stock photographs under the Unsplash License (free commercial use, no
 * attribution required). Credits are recorded anyway. Licence and "real photograph" status
 * were verified on each photo page on 14 Dec 2026, and each image was reviewed visually.
 * Files are optimised copies stored locally (no hotlinking).
 *
 * IMPORTANT: these images do not show Whizzonby staff, offices or clients. Alt text describes
 * what is visible and never implies otherwise.
 */
export interface Photo {
  src: string
  width: number
  height: number
  alt: string
  credit: string
  sourceUrl: string
  /** Preferred focal point for object-position when cropping. */
  position?: string
}

const unsplash = (id: string) => `https://unsplash.com/photos/${id}`

export const photos = {
  consultation: {
    src: "/images/photos/consultation-meeting.jpg", width: 2000, height: 1125,
    alt: "Colleagues in discussion around a meeting table in a bright office",
    credit: "Vitaly Gariev", sourceUrl: unsplash("Cnsh9WwhVCw"), position: "60% 40%",
  },
  code: {
    src: "/images/photos/code-on-screens.jpg", width: 2000, height: 1302,
    alt: "Source code displayed across computer monitors at a developer's desk",
    credit: "Jakub Żerdzicki", sourceUrl: unsplash("v-jFS1AsHXo"),
  },
  mobile: {
    src: "/images/photos/mobile-app-testing.jpg", width: 1333, height: 2000,
    alt: "A person holding a smartphone in front of a laptop showing code",
    credit: "Fahim Muntashir", sourceUrl: unsplash("v-FOvoL3onk"), position: "50% 35%",
  },
  dataCentre: {
    src: "/images/photos/data-centre.jpg", width: 1600, height: 2000,
    alt: "Rows of white server cabinets in a data centre",
    credit: "Tony Marinescu", sourceUrl: unsplash("fImCPTZ026U"),
  },
  security: {
    src: "/images/photos/security-engineer.jpg", width: 1126, height: 2000,
    alt: "An engineer at a workstation with several monitors showing terminal output",
    credit: "Esten Erbol", sourceUrl: unsplash("Nm_hDwuVtcw"), position: "50% 30%",
  },
  dataAnalysis: {
    src: "/images/photos/data-analysis-discussion.jpg", width: 2000, height: 1125,
    alt: "Two colleagues reviewing charts on a laptop",
    credit: "Vitaly Gariev", sourceUrl: unsplash("OZnnv0FCA6Y"),
  },
  transformation: {
    src: "/images/photos/transformation-workshop.jpg", width: 2000, height: 1125,
    alt: "A team arranging sticky notes on a glass wall during a workshop",
    credit: "Vitaly Gariev", sourceUrl: unsplash("TSyD0nGc0Bs"),
  },
  infrastructure: {
    src: "/images/photos/infrastructure-engineer.jpg", width: 1333, height: 2000,
    alt: "An engineer working on server equipment in a rack",
    credit: "Valentin Lacoste", sourceUrl: unsplash("ufT32_VFS-I"), position: "40% 40%",
  },
  team: {
    src: "/images/photos/team-discussion.jpg", width: 2000, height: 1125,
    alt: "A group of professionals in conversation in a modern office",
    credit: "Vitaly Gariev", sourceUrl: unsplash("5V6KbvRcnV8"),
  },
  workshop: {
    src: "/images/photos/planning-workshop.jpg", width: 2000, height: 1125,
    alt: "Colleagues reviewing ideas on sticky notes during a planning session",
    credit: "Vitaly Gariev", sourceUrl: unsplash("euNzbqwIIUI"),
  },
  collaboration: {
    src: "/images/photos/collaboration-session.jpg", width: 1334, height: 2000,
    alt: "A small team working together at a table with a presenter at a board",
    credit: "Sable Flow", sourceUrl: unsplash("T74mVg__F_k"), position: "50% 45%",
  },
  videoCall: {
    src: "/images/photos/video-call-workspace.jpg", width: 2000, height: 1333,
    alt: "A laptop showing a video call beside a houseplant",
    credit: "Compagnons", sourceUrl: unsplash("eTgMFFzroGc"),
  },
  remote: {
    src: "/images/photos/remote-collaboration.jpg", width: 1125, height: 2000,
    alt: "A laptop screen showing a video conference with several participants",
    credit: "Rodrigo Rodrigues", sourceUrl: unsplash("s8KDEUHJErQ"), position: "50% 30%",
  },
} satisfies Record<string, Photo>

export type PhotoKey = keyof typeof photos
