# Command: security-audit

Perform a security audit for the files or directories specified in $ARGUMENTS

## Steps
1. Read the files at path: $ARGUMENTS
2. Identify security risks
3. Write the results into `doc/audit-securite/` (encrypted by git-crypt), never into
   `doc/reviews` or another directory: the repository is public.
   - dated report: `doc/audit-securite/archives/<subject>_<YYYY-MM-DD>.md`
   - each action: a line in `doc/audit-securite/actions.md`, next free SEC number
   - open actions, by priority: `doc/audit-securite/README.md`
4. List the problems found during the analysis
5. Order the open problems by decreasing criticality in the README; do not create another todo list.

 