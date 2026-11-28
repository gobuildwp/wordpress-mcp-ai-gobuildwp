---
name: llms-txt
description: Check, preview and switch on the site's /llms.txt, the markdown summary of a site for AI assistants (llmstxt.org format). Activate when the user asks for an llms.txt, wants AI tools or chat assistants to understand the site, or asks whether the site has one.
---

# llms.txt

Three abilities:

- `gobuildwp/llms-txt-status`: what answers `/llms.txt` now (`served_by`: `file`, `other`,
  `this-kit`, `none` or `unknown`), the active SEO plugins and advice.
- `gobuildwp/llms-txt-preview`: the file this site would serve, without saving anything.
- `gobuildwp/set-llms-txt`: switch it on or off, and save `summary`, `details`, `sections`
  (`pages`, `posts`, `products`) and `limit`.

## Steps

1. Call `gobuildwp/llms-txt-status` first.
   - `file`: a real llms.txt already exists. Tell the user; never replace it.
   - `other`: another plugin (usually the SEO plugin) already serves one. Tell the user to use
     that plugin's llms.txt setting. Do not switch this one on.
   - `unknown` with an SEO plugin listed: ask the user to check that plugin's llms.txt setting
     first.
2. Call `gobuildwp/llms-txt-preview`. Write a `summary` of one or two plain sentences if the
   tagline is empty or generic, and drop sections that list nothing useful.
3. Show the user the preview, then call `gobuildwp/set-llms-txt` with `enabled: true` and the
   same settings.
4. To switch it off, call `gobuildwp/set-llms-txt` with `enabled: false`, or undo the change
   with its `change_id`.

## Rules

- The file lists published, public, password-free content only.
- Never put keyword lists in `summary` or `details`. Write for a reader, not a crawler.
- llms.txt is optional and search engines do not rank on it. Do not promise traffic from it.
