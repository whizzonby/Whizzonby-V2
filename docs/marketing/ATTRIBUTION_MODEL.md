# Attribution Model

## What is captured

With **marketing consent** only, the browser keeps the UTM parameters of the link that brought the visitor, for the current tab session (`sessionStorage`, never a cookie): a **first touch** (the first campaign link this session) and a **last touch** (the most recent), each with the landing path. When the visitor submits a project or procurement enquiry, both touches are sent with it. Without consent nothing is captured and the enquiry's channel is **Unknown**: nothing is guessed from referrers.

A campaign landing page's own form also sends the page's campaign, which needs no consent because it describes the page the form is on, not the visitor.

## How the channel is decided

1. `utm_medium` of the last touch, else the first touch, mapped to a channel: organic search, email, social, paid, partnership, event, procurement, referral, direct, other.
2. Otherwise the campaign's channel (from the landing page or a matching `utm_campaign`).
3. Otherwise **Unknown**.

## How it flows

Enquiry (`attribution`, `channel`, `marketing_campaign_id`, `landing_page_id`) → converted lead (copies channel and campaign) → commercial opportunity (copies them) → proposals and contracts linked to the opportunity. Campaign reports therefore show, per campaign: landing views, enquiries, qualified leads, opportunities, submitted proposals, closed-won opportunities and **confirmed contract value per currency** (executed, active or completed contracts). A tender pursued commercially counts once, through its linked opportunity.

## What it doesn't do

- No multi-touch weighting, no cross-device identity, no fingerprinting.
- No acquisition cost or return on investment: actual spend isn't recorded.
- Rates need a real denominator; without measured views a rate is "Not available".

## Limitations

Consent rates, blocked storage and multiple devices mean attribution undercounts. Treat channel figures as directional and look at the CRM for the full picture.
