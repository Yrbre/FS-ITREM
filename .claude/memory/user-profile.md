---
name: user-profile
description: "Who the user is and how they like to work on ITREM (language, PM workflow, plugins)"
metadata:
  node_type: memory
  type: user
  originSessionId: 93b3096d-1a61-4aeb-bd21-42cafac6343f
  modified: 2026-12-02T02:39:02.940Z
---

Bariq — IT staff building ITREM (IT renewal & reminder app) for their office. Communicates in **Indonesian**; all reports/plans must be in Indonesian.

Works through the `/pm` skill: Claude acts as Project Manager, delegates to `backend` / `frontend` subagents, verifies results itself (tests, typecheck, build), writes plans as `plan/mNN-*.md` first and waits for review/revision before executing ("jangan langsung dikerjakan, buatkan dulu plannya").

Wants agents to use the **ponytail** plugin/skills; when it shows "Unknown skill", ask them to run `/reload-plugins`.

Related: [[itrem-safety-rules]], [[itrem-laporan-json]], [[itrem-stack-conventions]].
