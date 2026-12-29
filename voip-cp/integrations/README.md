# Product adapters

This directory is outside the public web root. Implement separate server-side
adapters in asterisk/, freeswitch/ and queues/. The [Asterisk adapter](asterisk/README.md) manages PJSIP Realtime when configured. Each integration must have explicit product-level
authorization (deny by default), its own credentials from a secret store,
bounded timeouts, TLS validation where supported, and auditable write actions.
Do not use the inherited OpenSIPS permission for unrelated products by default.
