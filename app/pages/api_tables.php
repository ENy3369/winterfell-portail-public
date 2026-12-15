<?php
// Tables actives de la page Casino : le widget se recharge toutes les quelques secondes.
session_write_close();
json_out(['html' => active_tables_html()]);
