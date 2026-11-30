--
--  Comment Meta Language Constructs:
--
--  #IfNotTable
--    argument: table_name
--    behavior: if the table_name does not exist,  the block will be executed

--  #IfTable
--    argument: table_name
--    behavior: if the table_name does exist, the block will be executed

--  #IfColumn
--    arguments: table_name colname
--    behavior:  if the table and column exist,  the block will be executed

--  #IfMissingColumn
--    arguments: table_name colname
--    behavior:  if the table exists but the column does not,  the block will be executed

--  #IfNotColumnType
--    arguments: table_name colname value
--    behavior:  If the table table_name does not have a column colname with a data type equal to value, then the block will be executed

--  #IfNotColumnTypeDefault
--    arguments: table_name colname value value2
--    behavior:  If the table table_name does not have a column colname with a data type equal to value and a default equal to value2, then the block will be executed

--  #IfNotRow
--    arguments: table_name colname value
--    behavior:  If the table table_name does not have a row where colname = value, the block will be executed.

--  #IfNotRow2D
--    arguments: table_name colname value colname2 value2
--    behavior:  If the table table_name does not have a row where colname = value AND colname2 = value2, the block will be executed.

--  #IfNotRow3D
--    arguments: table_name colname value colname2 value2 colname3 value3
--    behavior:  If the table table_name does not have a row where colname = value AND colname2 = value2 AND colname3 = value3, the block will be executed.

--  #IfNotRow4D
--    arguments: table_name colname value colname2 value2 colname3 value3 colname4 value4
--    behavior:  If the table table_name does not have a row where colname = value AND colname2 = value2 AND colname3 = value3 AND colname4 = value4, the block will be executed.

--  #IfNotRow2Dx2
--    desc:      This is a very specialized function to allow adding items to the list_options table to avoid both redundant option_id and title in each element.
--    arguments: table_name colname value colname2 value2 colname3 value3
--    behavior:  The block will be executed if both statements below are true:
--               1) The table table_name does not have a row where colname = value AND colname2 = value2.
--               2) The table table_name does not have a row where colname = value AND colname3 = value3.

--  #IfRow
--    arguments: table_name colname value
--    behavior:  If the table table_name does have a row where colname = value, the block will be executed.

--  #IfRow2D
--    arguments: table_name colname value colname2 value2
--    behavior:  If the table table_name does have a row where colname = value AND colname2 = value2, the block will be executed.

--  #IfRow3D
--        arguments: table_name colname value colname2 value2 colname3 value3
--        behavior:  If the table table_name does have a row where colname = value AND colname2 = value2 AND colname3 = value3, the block will be executed.

--  #IfRowIsNull
--    arguments: table_name colname
--    behavior:  If the table table_name does have a row where colname is null, the block will be executed.

--  #IfIndex
--    desc:      This function is most often used for dropping of indexes/keys.
--    arguments: table_name colname
--    behavior:  If the table and index exist the relevant statements are executed, otherwise not.

--  #IfNotIndex
--    desc:      This function will allow adding of indexes/keys.
--    arguments: table_name colname
--    behavior:  If the index does not exist, it will be created

--  #EndIf
--    all blocks are terminated with a #EndIf statement.

-- Odovita fork: this file holds only the Recall Board changes, which are proposed upstream for
-- 8.6.0 (branch feat/recall-board-multiple-recalls). When the fork moves to upstream 8.6.0,
-- take upstream's file and keep these blocks if upstream did not merge them; every block is
-- guarded by an #If directive, so running them twice changes nothing.

-- Recall Board: a patient can have several recalls, and a recall is completed instead of deleted.
-- The unique key allowed one recall per patient; a plain index on the patient replaces it.
#IfIndex medex_recalls r_PRACTID
ALTER TABLE `medex_recalls` DROP INDEX `r_PRACTID`;
#EndIf

#IfNotIndex medex_recalls r_pid
CREATE INDEX `r_pid` ON `medex_recalls` (`r_pid`);
#EndIf

#IfNotColumnTypeDefault medex_recalls r_PRACTID int(11) 0
ALTER TABLE `medex_recalls` MODIFY `r_PRACTID` int(11) NOT NULL DEFAULT 0;
#EndIf

#IfMissingColumn medex_recalls r_status
ALTER TABLE `medex_recalls` ADD `r_status` varchar(20) NOT NULL DEFAULT 'open' COMMENT 'open or done';
#EndIf

#IfMissingColumn medex_recalls r_completed_at
ALTER TABLE `medex_recalls` ADD `r_completed_at` datetime DEFAULT NULL COMMENT 'When the recall was marked done';
#EndIf

#IfMissingColumn medex_recalls r_completed_by
ALTER TABLE `medex_recalls` ADD `r_completed_by` bigint(20) DEFAULT NULL COMMENT 'users.id of who marked the recall done';
#EndIf

-- The progress log (phone calls, notes, postcards, labels) now belongs to one recall. Existing
-- rows are addressed as recall_<pid>, which names exactly one recall while the unique key held.
#IfMissingColumn medex_outgoing msg_recall_id
ALTER TABLE `medex_outgoing` ADD `msg_recall_id` int(11) DEFAULT NULL COMMENT 'medex_recalls.r_ID when the row is progress on a recall';
ALTER TABLE `medex_outgoing` ADD INDEX `msg_recall_id` (`msg_recall_id`);
UPDATE `medex_outgoing` AS o
    JOIN `medex_recalls` AS r ON o.`msg_pc_eid` = CONCAT('recall_', r.`r_pid`)
    SET o.`msg_recall_id` = r.`r_ID`;
#EndIf

-- Recall Board: Complete Recalls Automatically is off for new installs. A site that already
-- has recalls keeps today's behaviour, where a newly scheduled appointment clears the recall.
#IfNotRow globals gl_name rcb_auto_complete
INSERT INTO `globals` (`gl_name`, `gl_index`, `gl_value`)
SELECT 'rcb_auto_complete', 0, '1' FROM DUAL
WHERE EXISTS (SELECT 1 FROM `medex_recalls`);
#EndIf

-- A recall's progress rows are keyed "recall_<pid>". varchar(11) cut that key off for
-- patient ids of 10000 and up, so their progress was stored but never found again.
#IfNotColumnType medex_outgoing msg_pc_eid varchar(20)
ALTER TABLE `medex_outgoing` MODIFY `msg_pc_eid` varchar(20) NOT NULL;
#EndIf

-- Recall Board: an optional type per recall (vaccination, medication review, ...), from an editable list.
#IfMissingColumn medex_recalls r_type
ALTER TABLE `medex_recalls` ADD `r_type` varchar(31) NOT NULL DEFAULT '' COMMENT 'option_id from list recall_type' AFTER `r_reason`;
#EndIf

#IfNotRow2D list_options list_id lists option_id recall_type
INSERT INTO list_options (list_id, option_id, title, seq, is_default, option_value) VALUES ('lists','recall_type','Recall Type',0,1,0);
INSERT INTO list_options (list_id, option_id, title, seq, is_default, activity) VALUES ('recall_type','examination','Examination',10,0,1);
INSERT INTO list_options (list_id, option_id, title, seq, is_default, activity) VALUES ('recall_type','vaccination','Vaccination',20,0,1);
INSERT INTO list_options (list_id, option_id, title, seq, is_default, activity) VALUES ('recall_type','medication','Medication Review',30,0,1);
INSERT INTO list_options (list_id, option_id, title, seq, is_default, activity) VALUES ('recall_type','lab','Lab Test',40,0,1);
#EndIf

-- A catch-all type, so a practice can require a type on every recall.
#IfNotRow2D list_options list_id recall_type option_id other
INSERT INTO list_options (list_id, option_id, title, seq, is_default, activity) VALUES ('recall_type','other','Other',90,0,1);
#EndIf

-- Recall Board settings: the reminder columns stay as they were until a practice turns them off.
#IfNotRow globals gl_name rcb_show_mail
INSERT INTO `globals` (`gl_name`, `gl_index`, `gl_value`) VALUES ('rcb_show_mail', 0, '1');
#EndIf

#IfNotRow globals gl_name rcb_show_phone
INSERT INTO `globals` (`gl_name`, `gl_index`, `gl_value`) VALUES ('rcb_show_phone', 0, '1');
#EndIf

#IfNotRow globals gl_name rcb_require_type
INSERT INTO `globals` (`gl_name`, `gl_index`, `gl_value`) VALUES ('rcb_require_type', 0, '0');
#EndIf
