-- Rule 23 (name contains android) must not retype a device that already has a type, e.g. one typed from mDNS.
-- Changes the rule only while it still has the shipped inputs.
UPDATE rules
SET inputs = '[{"table":"devices","attribute":"name","operator":"li","value":"android"},{"table":"devices","attribute":"type","operator":"in","value":"unknown,unclassified,"}]'
WHERE id = 23
  AND inputs = '[{"table":"devices","attribute":"name","operator":"li","value":"android"}]';
