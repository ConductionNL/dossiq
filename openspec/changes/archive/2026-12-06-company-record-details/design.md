# Design: company-record-details

Names say what the field holds, not which board needs it. Text fields stay text ("in words") where the register
gives prose (registration channel, shielding), so a portal shows them as given. No new code: the schema change is
configuration and is imported by the register.d fragment's version bump (1.8.0 to 1.9.0).
