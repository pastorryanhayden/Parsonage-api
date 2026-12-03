# The Parsonage Alexa skill

A private skill that only your family's Echo devices use. It stays in development mode in your
Amazon developer account, so it never needs Amazon's review.

## Set it up

1. On the Family page of the web app, choose **Make an Alexa link** and copy it.
2. Sign in at developer.amazon.com with the Amazon account your Echo devices use, open the
   Alexa console and create a skill: a **Custom** model, **Provision your own** backend, start
   from scratch.
3. Under **Interaction Model**, open the **JSON Editor**, paste in
   [`interaction-model.json`](interaction-model.json), then **Save** and **Build**. The invocation
   name is "the parsonage"; change it there if you'd like another.
4. Under **Endpoint**, choose **HTTPS**, paste the link from step 1 as the default region's URL,
   and for the certificate choose "My development endpoint has a certificate from a trusted
   certificate authority" (Forge's Let's Encrypt certificate is one).
5. Under **Test**, set testing to **Development**. The skill now works on every Echo signed in
   to that Amazon account.
6. Optional, but safer: copy the skill ID from the console (it starts `amzn1.ask.skill.`) and
   set `ALEXA_SKILL_IDS` to it in the server's `.env`, so only your skill can use the link.

## What you can say

- "Alexa, tell the parsonage to add milk, eggs and bread."
- "Alexa, ask the parsonage what's on the Walmart list."
- "Alexa, ask the parsonage what's for dinner tomorrow."
- "Alexa, ask the parsonage what's on the calendar this weekend."

Items go to the store they're usually bought at, or "Either" if they're new, and show as
added by Alexa. If the link is turned off on the Family page, the skill stops working.
