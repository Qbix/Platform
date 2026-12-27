<?php

include_once(dirname(__FILE__).'/../Db.php');

/**
 * @module Db
 */

interface Db_Query_Interface
{
	/**
	 * Interface that an adapter must support
	 * to implement the Db class.
	 * @class Db_Query_Interface
	 * @constructor
	 * @param {Db_Interface} $db The database connection
	 * @param {integer} $type The type of the query. See class constants beginning with TYPE_ .
	 * @param {array} $clauses The clauses to add to the query right away
	 * @param {array} $parameters The parameters to add to the query right away (to be bound when executing)
	 */
	//function __construct (
	//	Db_Interface $db, 
	//	$type, 
	//	array $clauses = array(), 
	//	array $parameters = array())

	/**
	 * Builds the query from the clauses
	 * @method build
	 */
	function build ();
	
	/**
	 * Just builds the query and returns the string that would
	 * be sent to $pdo->prepare().
	 * If this results in an exception, the string will contain
	 * the exception instead.
	 * @method __toString
	 */
	function __toString ();

	/**
	 * Surrounds an identifier with quotes to be inserted into a statement
	 * @method quoted
	 * @param {string} $identifier
	 */
	static function quoted($identifier);

	/**
	 * Gets the SQL that would be executed with the execute() method.
	 * @method getSQL
	 * @param {callable} [$callback=null] If not set, this function returns the generated SQL string.
	 *  If it is set, this function calls $callback, passing it the SQL
	 *  string, and then returns $this, for chainable interface.
	 * @return {string|Db_Query} Depends on whether $callback is set or not.
	 */
	function getSQL ($callback = null);

	/**
	 * Gets a clause from the query
	 * @method getClause
	 * @param {string} $clauseName
	 * @param {boolean} [$withAfter=false]
	 * @return {mixed} If $withAfter is true, returns array($clause, $after) otherwise just returns $clause
	 */
	function getClause($clauseName, $withAfter = false);

	/**
	 * Merges additional replacements over the default replacement array,
	 * which is currently just
	 * @example
	 *       array ( 
	 *          '{{prefix}}' => $conn['prefix'] 
	 *       )
	 *
	 *  The replacements array is used to replace strings in the SQL
	 *  before using it. Watch out, because it may replace more than you want!
	 * @method replace
	 * @param {array} [$replacements=array()] This must be an array.
	 */
	function replace(array $replacements = array());

	/**
	 * Override which column to base the CASE statements on
	 * @method basedOn
	 * @param {array} [$basedOn=array()] This must be an associative array where the keys are the column names and the values are the column names to base the CASE statements on. If a key is missing, it is assumed that the column name is the same as the basedOn value.
	 */
	function basedOn(array $basedOn = array());

	/**
	 * You can bind more parameters to the query manually using this method.
	 * These parameters are bound in the order they are passed to the query.
	 * Here is an example:
	 * @example
	 * 	$result = $db->select('*', 'foo')
	 * 		->where(array('a' => $a))
	 * 		->andWhere('a = :moo')
	 * 		->bind(array('moo' => $moo))
	 * 		->execute();
	 *
	 * @method bind
	 * @param {array} [$parameters=array()] An associative array of parameters. The query should contain :name,
	 *  where :name is a placeholder for the parameter under the key "name".
	 *  The parameters will be properly escaped.
	 *  You can also have the query contain question marks (the binding is
	 *  done using PDO), but then the order of the parameters matters.
	 * @chainable
	 */
	function bind(array $parameters = array());
	
	/**
	 * Executes a query against the database and returns the result set.
	 * @method execute
	 * @param {boolean} [$prepare_statement=false] Defaults to false. If true, a PDO statement will be prepared
	 *  from the query before it is executed. It is also saved for
	 *  future invocations to use.
	 *  Do this only if the statement will be executed many times with
	 *  different parameters. Basically you would use "->bind(...)" between 
	 *  invocations of "->execute()".
	 * @param {array|string} [$shards] You can pass a shard name here, or an array
	 *  where the keys are shard names and the values are the query to execute.
	 *  This will bypass the usual sharding algorithm.
	 * @return {Db_Result}
	 *  The Db_Result object containing the PDO statement that resulted
	 *  from the query.
	 */
	function execute ($prepare_statement = false, $shards = null);
	
	/**
	 * Begins a transaction right before executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method begin
	 * @param {string} [$lockType='FOR UPDATE'] Defaults to 'FOR UPDATE', but can also be 'LOCK IN SHARE MODE'
	 * or set it to null to avoid adding a "LOCK" clause
	 * @param {string} [$transactionKey=null] Passing a key here makes the system throw an
	 *  exception if the script exits without a corresponding commit by a query with the
	 *  same transactionKey or with "*" as the transactionKey to "resolve" this transaction.
	 * @chainable
	 */
	function begin($lockType = null, $transactionKey = null);
	
	/**
	 * Rolls back a transaction right before executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method rollback
	 * @chainable
	 */
	function rollback();
	
	/**
	 * Commits a transaction right after executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method commit
	 * @param {string} [$transactionKey=null] Pass a transactionKey here to "resolve" a previously
	 *  executed that began a transaction with ->begin(). This is to guard against forgetting
	 *  to "resolve" a begin() query with a corresponding commit() or rollback() query
	 *  from code that knows about this transactionKey. Passing a transactionKey that doesn't
	 *  match the latest one on the transaction "stack" also generates an error.
	 *  Passing "*" here matches any transaction key that may have been on the top of the stack.
	 * @chainable
	 */
	function commit($transactionKey = null);
	
	/**
	 * Creates a query to select fields from one or more tables.
	 * @method select
	 * @param {string|array} $fields The fields as strings, or array of alias=>field
	 * @param {string|array} [$tables=''] The tables as strings, or array of alias=>table
	 * @param {boolean} [$reuse=true] If $tables is an array, and select() has
	 *  already been called with the exact table name and alias
	 *  as one of the tables in that array, then
	 *  this table is not appended to the tables list if
	 *  $reuse is true. Otherwise it is. $reuse is true by default.
	 *  This is really just for using in your hooks.
	 * @chainable
	 */
	function select ($fields, $tables = '', $reuse = true);

	/**
	 * Joins another table to use in the query
	 * @method join
	 * @param {string} $table The name of the table. May also be "name AS alias".
	 * @param {Db_Expression|array|string} $condition The condition to join on. Thus, JOIN table ON ($condition)
	 * @param {string} [$join_type='INNER'] The string to prepend to JOIN, such as 'INNER', 'LEFT OUTER', etc.
	 * @chainable
	 */
	function join ($table, $condition, $join_type = 'INNER');

	/**
	 * Adds a WHERE clause to a query
	 * @method where
	 * @param {Db_Expression|array} $criteria An associative array of expression => value pairs. 
	 *  The values are automatically escaped using PDO placeholders.
	 *  Or, this could be a Db_Expression object.
	 * @chainable
	 */
	function where ($criteria);

	/**
	 * Adds to the WHERE clause, like this:   "... AND (x OR y OR z)",
	 * where x, y and z are the arguments to this function.
	 * @method andWhere
	 * @param {Db_Expression|string} $criteria
	 * @param {Db_Expression|string} [$or_criteria=null]
	 * @chainable
	 */
	function andWhere ($criteria, $or_criteria = null);

	/**
	 * Adds to the WHERE clause, like this:   "... OR (x AND y AND z)",
	 * where x, y and z are the arguments to this function.
	 * @method orWhere
	 * @param {Db_Expression|string} $criteria
	 * @param {Db_Expression|string} [$and_criteria=null]
	 * @chainable
	 */
	function orWhere ($criteria, $and_criteria = null);

	/**
	 * Adds a GROUP BY clause to a query
	 * @method groupBy
	 * @param {Db_Expression|string} $expression
	 * @chainable
	 */
	function groupBy ($expression);

	/**
	 * Adds a HAVING clause to a query
	 * @method having
	 * @param {Db_Expression|array} $criteria An associative array of expression => value pairs.
	 *  The values are automatically escaped using PDO placeholders.
	 *  Or, this could be a Db_Expression object.
	 * @chainable
	 */
	function having ($criteria);
	
	/**
	 * Adds an ORDER BY clause to the query
	 * @method orderBy
	 * @param {Db_Expression|string} $expression A string or Db_Expression with the expression to order the results by.
	 * @param {boolean} [$ascending=true] If false, sorts results as ascending, otherwise descending.
	 * @chainable
	 */
	function orderBy ($expression, $ascending = true);

	/**
	 * Adds optional LIMIT and OFFSET clauses to the query
	 * @method limit
	 * @param {integer} $limit A non-negative integer showing how many rows to return
	 * @param {integer} [$offset=null] Optional. A non-negative integer showing what row to start the result set with.
	 * @chainable
	 */
	function limit ($limit, $offset = null);

	
	/**
	 * Adds a SET clause to an UPDATE statement
	 * @method set
	 * @param {array} $updates An associative array of column => value pairs. 
	 *  The values are automatically escaped using PDO placeholders.
	 * @chainable
	 */
	function set (array $updates);

	/**
	 * Fetches an array of database rows matching the query.
	 * If this exact query has already been executed and
	 * fetchAll() has been called on the Db_Result, and
	 * the return value was cached by the Db_Result, then
	 * that cached value is returned, unless $this->ignoreCache is true.
	 * Otherwise, the query is executed and fetchAll() is called on the result.
	 * 
	 * See [PDO documentation](http://us2.php.net/manual/en/pdostatement.fetchall.php)
	 * @method fetchAll
	 * @param {enum} $fetch_style=PDO::FETCH_BOTH
	 * @param {enum} $column_index=null
	 * @param {array} $ctor_args=null
	 * @return {array}
	 */
	function fetchAll(
		$fetch_style = PDO::FETCH_BOTH, 
		$column_index = null,
		array $ctor_args = array());
		
	/**
	 * Fetches an array of Db_Row objects.
	 * If this exact query has already been executed and
	 * fetchAll() has been called on the Db_Result, and
	 * the return value was cached by the Db_Result, then
	 * that cached value is returned, unless $this->ignoreCache is true.
	 * Otherwise, the query is executed and fetchDbRows() is called on the result.
	 * @method fetchDbRows
	 * @param {string} [$class_name='Db_Row'] The name of the class to instantiate and fill objects from.
	 *  Must extend Db_Row.
	 * @param {string} [$fields_prefix=''] This is the prefix, if any, to strip out when fetching the rows.
	 * @param {string} [$by_field=null] A field name to index the array by.
	 *  If the field's value is NULL in a given row, that row is just appended
	 *  in the usual way to the array.
	 * @return {array}
	 */
	function fetchDbRows(
		$class_name = 'Db_Row', 
		$fields_prefix = '',
		$by_field = null
	);

	/**
	 * Adds an ON DUPLICATE KEY UPDATE clause to an INSERT statement.
	 * Different database adapters handle this differently
	 * @method onDuplicateKeyUpdate
	 * @param {array} $updates An associative array of column => value pairs. 
	 *  The values are automatically escaped using PDO placeholders.
	 * @chainable
	 */
	function onDuplicateKeyUpdate ($updates);

	/**
	 * This function provides an easy way to provide additional clauses to the query.
	 * @method options
	 * @param {array} $options An associative array of key => value pairs, where the key is 
	 *  the name of the method to call, and the value is the array of arguments. 
	 *  If the value is not an array, it is wrapped in one.
	 * @chainable
	 */
	function options ($options);

};

/**
 * This class lets you create and use Db queries.
 * @class Db_Query
 * @extends Db_Expression
 */

abstract class Db_Query extends Db_Expression
{	
	/*
	 * Types of queries available right now
	 */
	/**
	 * Raw query
	 * @property TYPE_RAW
	 * @type integer
	 * @final
	 */
	const TYPE_RAW = 1;
	/**
	 * Select query
	 * @property TYPE_SELECT
	 * @type integer
	 * @final
	 */
	const TYPE_SELECT = 2;
	/**
	 * Insert query
	 * @property TYPE_INSERT
	 * @type integer
	 * @final
	 */
	const TYPE_INSERT = 3;
	/**
	 * Update query
	 * @property TYPE_UPDATE
	 * @type integer
	 * @final
	 */
	const TYPE_UPDATE = 4;
	/**
	 * Delete query
	 * @property TYPE_DELETE
	 * @type integer
	 * @final
	 */
	const TYPE_DELETE = 5;
	/**
	 * Rollback query
	 * @property TYPE_ROLLBACK
	 * @type integer
	 * @final
	 */
	const TYPE_ROLLBACK = 6;
	
	/**
	 * Default length of the hash used for sharding
	 * @property HASH_LEN
	 * @type integer
	 * @final
	 * @default 7
	 */
	const HASH_LEN = 7;

	/**
	 * The object implementing Db_Interface that this query uses
	 * @property $db
	 * @type Db
	 */
	public $db;

	/**
	 * The type of query this is (select, insert, etc.)
	 * @property $type
	 * @type integer
	 */
	public $type;

	/**
	 * The tables operated with query
	 * @property $table
	 * @type string
	 */
	public $table;

	/**
	 * The name of the class to instantiate when fetching database rows.
	 * @property $className
	 * @type string
	 */
	public $className;

	/**
	 * Clauses that this query has (WHERE, ORDER BY, etc.)
	 * @property $clauses
	 * @type array
	 * @default array()
	 */
	protected $clauses = array();

	/**
	 * Any additional text that comes after a clause
	 * @property $after
	 * @type array
	 * @default array()
	 */
	protected $after = array();

	/**
	 * Sometimes tells the build() function not to quote the value,
	 * e.g. if it is numeric
	 * @property $dontQuote
	 * @type array
	 * @default array()
	 */
	public $dontQuote = array();

	/**
	 * Whether to gather backtraces on exceptions
	 * @property $backtracesOnExceptions
	 * @type boolean
	 */
	public static $backtracesOnExceptions = false;

	/**
	 * If this query is prepared, this would point to the
	 * PDOStatement object
	 * @property $statement
	 * @type PDOStatement
	 * @default null
	 */
	protected $statement = null;

	/**
	 * The context of the query. Contains the following keys:
	 *
	 * * 'callback' => the function or method to call back
	 * * 'args' => the arguments to pass to that function or method
	 *
	 * @property $context
	 * @type array
	 * @default null
	 */
	protected $context = null;

	/**
	 * Strings to replace in the query, if getSQL() or execute() is called
	 * @property $replacements
	 * @type array
	 * @default array()
	 */
	protected $replacements = array();

	/**
	 * Can be used to set which column to base the CASE statements on
	 * @property $basedOn
	 * @type array
	 * @default array()
	 */
	protected $basedOn = array();

	/**
	 * Whether to use the cache or not
	 * @property $ignoreCache
	 * @type boolean
	 * @default false
	 */
	protected $ignoreCache = false;

	/**
	 * Criteria used for sharding the query
	 * @property $criteria
	 * @type array
	 * @default array()
	 */
	protected $criteria = array();

	/**
	 * Whether to cache or not
	 * @property $caching
	 * @type boolean
	 * @default false
	 */
	protected $caching = null;

	/**
	 * The time when execution of this query started.
	 * Useful for debugging and performance tracking.
	 * @property $startedTime
	 * @type float|null
	 * @default null
	 */
	public $startedTime = null;

	/**
	 * The time when execution of this query ended.
	 * Useful for debugging and performance tracking.
	 * @property $endedTime
	 * @type float|null
	 * @default null
	 */
	public $endedTime = null;

	/**
	 * Whether to use deferred join optimization during execution.
	 * Can be set to true to allow joins to be executed in a delayed fashion.
	 * @property $useDeferredJoin
	 * @type boolean
	 * @default false
	 */
	public $useDeferredJoin = false;

	/**
	 * Whether this query is an INSERT ... SELECT query.
	 * Used internally to adjust behavior during query building and execution.
	 * @property $isInsertSelectQuery
	 * @type boolean
	 * @default false
	 */
	protected $isInsertSelectQuery = false;

	/**
	 * The unique key associated with the transaction this query is part of.
	 * Used internally to track and manage nested or concurrent transactions.
	 * @property $transactionKey
	 * @type string|null
	 * @default null
	 */
	protected $transactionKey = null;

	/**
	 * Whether the timezone has already been set for the current process.
	 * Used internally to avoid repeated timezone configuration.
	 * @property static $setTimezoneDone
	 * @type boolean|null
	 * @default null
	 */
	protected static $setTimezoneDone;

	/**
	 * A map of active nested transactions per connection or context.
	 * Used to manage rollback/commit logic when multiple transactions are nested.
	 * @property static $nestedTransactions
	 * @type array
	 * @default array()
	 */
	protected static $nestedTransactions = array();

	/**
	 * The number of currently active nested transactions for this query.
	 * Used internally to determine commit/rollback behavior.
	 * @property $nestedTransactionCount
	 * @type integer
	 * @default 0
	 */
	public $nestedTransactionCount = 0;

	/**
	 * Symbolic constant for "do not change this field" during upsert
	 * @var object
	 */
	private static $DONT_CHANGE;

	/**
	 * Returns the unique sentinel object for DONT_CHANGE
	 * @return object
	 */
	public static function DONT_CHANGE() {
		if (!self::$DONT_CHANGE) {
			self::$DONT_CHANGE = new \stdClass();
		}
		return self::$DONT_CHANGE;
	}

	/**
	 * Creates a deep, parameter-safe copy of this query.
	 *
	 * All embedded Db_Expression instances are cloned and rewritten so that
	 * their parameter placeholders are uniquely namespaced. This allows the
	 * copied query (and any of its subqueries or expressions) to be safely
	 * reused, combined, or injected multiple times into a larger query
	 * without parameter collisions.
	 *
	 * Execution-related state (prepared statements, timing, transactions)
	 * is cleared, and parameters are rebuilt from scratch during the copy
	 * process.
	 *
	 * @method copy
	 * @return {Db_Query_Mysql} A deep copy of the query, safe for reuse
	 */
	function copy()
	{
		/** @var Db_Query_Mysql $q */
		$q = clone $this;

		// Reset execution state
		$q->statement = null;
		$q->startedTime = null;
		$q->endedTime = null;
		$q->nestedTransactionCount = 0;

		// Defensive array copies
		$q->clauses      = $this->clauses;
		$q->after        = $this->after;
		$q->criteria     = $this->criteria;
		$q->dontQuote    = $this->dontQuote;
		$q->replacements = $this->replacements;
		$q->basedOn      = $this->basedOn;
		$q->parameters   = $this->parameters;

		// 1) Rename query-level placeholders everywhere
		$this->renameQueryParameters($q);

		// 2) Deep-copy expressions inside clauses (expression-level renaming)
		foreach ($q->clauses as $name => $clause) {
			$q->clauses[$name] = $this->copyClause($clause, $q);
		}
		foreach ($q->after as $name => $clause) {
			$q->after[$name] = $this->copyClause($clause, $q);
		}

		return $q;
	}

	/**
	 * Computes the adapter class name for a given Db instance.
	 * Example: Db_Mysql to Db_Query_Mysql
	 *
	 * @method adapterClass
	 * @static
	 * @param {Db} $db The Db adapter instance
	 * @return {string} The resolved adapter class name
	 */
	public static function adapterClass(Db_Interface $db)
	{
		$parts = explode('_', get_class($db));

		if ($parts[0] === 'Db' && $parts[1] !== 'Query') {
			$parts[0] = 'Db_Query';
		}

		return implode('_', $parts);
	}

	/**
	 * Resolves the adapter class name for a given Db instance.
	 *
	 * @method adapter
	 * @static
	 * @param {Db} $db The Db adapter instance (e.g. instance of Db_Mysql)
	 * @param {mixed} ...$args Optional extra arguments (query type, clauses, etc.)
	 * @return {string} The resolved Db_Query_* adapter class name
	 * @throws {Exception} If the adapter class does not exist
	 *
	 * @example
	 *     $db = new Db_Mysql("main");
	 *     Db_Query::adapter($db); // "Db_Query_Mysql"
	 */
	public static function adapter(Db_Interface $db)
	{
		// Collect optional args (PHP 5.2–style)
		$args = func_get_args();
		array_shift($args); // remove $db

		// Ask helper to compute the adapter class
		$adapter = self::adapterClass($db);

		// Verify class exists
		if (!class_exists($adapter)) {
			throw new Exception("Query adapter class '$adapter' not found");
		}

		// For now just return the adapter class name.
		// Future: $args can be used for more granular resolution.
		return $adapter;
	}

	/**
	 * This class lets you create and use Db queries
	 * @class Db_Query
	 * @extends Db_Query
	 * @constructor
	 * @param {Db_Interface} $db An instance of a Db adapter
	 * @param {integer} $type The type of the query. See class constants beginning with TYPE_ .
	 * @param {array} [$clauses=array()] The clauses to add to the query right away
	 * @param {array} [$parameters=array()] The parameters to add to the query right away (to be bound when executing). Values corresponding to numeric keys replace question marks, while values corresponding to string keys replace ":key" placeholders, in the SQL.
	 * @param {array} [$tables=null] The tables operated with query
	 */
	function __construct (
		Db_Interface $db,
		$type,
		array $clauses = array(),
		array $parameters = array(),
		$table = null)
	{
		$this->db = $db;
		$this->type = $type;
		$this->table = $table;
		$this->parameters = array();
		foreach ($parameters as $key => $value) {
			if ($value instanceof Db_Expression) {
				if (is_array($value->parameters)) {
					$this->parameters = array_merge(
						$this->parameters,
						$value->parameters);
				}
			} else {
				$this->parameters[$key] = $value;
			}
		}

		// and now, for sharding
		if ($type === Db_Query::TYPE_INSERT || $type === Db_Query::TYPE_ROLLBACK) {
			$this->criteria = $parameters;
		}

		$conn = $this->db->connection();
		$prefix = empty($conn['prefix']) ? '' : $conn['prefix'];
		$app = Q::app();
		$this->replacements = array(
			'{{prefix}}' => $prefix,
			'{{app}}' => $app
		);
		if (isset($db->dbname)) {
			$this->replacements['{{dbname}}'] = $db->dbname;
		}

		// Put default contents in the clauses
		// in case the query gets run.
		if (count($clauses) > 0) {
			$this->clauses = $clauses;
		} else {
			switch ($type) {
				case Db_Query::TYPE_SELECT:
					$this->clauses = array(
						'SELECT' => '',
						'FROM' => '',
						'WHERE' => ''
					);
					break;
				case Db_Query::TYPE_INSERT:
					$this->clauses = array('INTO' => '', 'VALUES' => '');
					break;
				case Db_Query::TYPE_UPDATE:
					$this->clauses = array(
						'UPDATE' => array(),
						'SET' => array()
					);
					break;
				case Db_Query::TYPE_DELETE:
					break;
				case Db_Query::TYPE_RAW:
					break;
				case Db_Query::TYPE_ROLLBACK:
					$this->clauses = array("ROLLBACK" => true);
					break;
				default:
					throw new Exception("unknown query type", - 1);
			}
		}
	}

	/**
	 * Connects to database
	 * @method reallyConnect
	 * @protected
	 * @param {string} [$shardName=null]
	 * @return {PDO} The PDO object for connection
	 */
	protected function reallyConnect($shardName = null, &$shardInfo = null)
	{
		if (class_exists('Q')) {
			/**
			 * @event Db/reallyConnect {before}
			 * @param {Db_Query} query
			 * @param {string} 'shardName'
			 */
			Q::event(
				'Db/reallyConnect',
				array('query' => $this, 'shardName' => $shardName),
				'before'
			);
		}
		return $this->db->reallyConnect($shardName, $shardInfo);
	}

	/**
	 * Gets the SQL that would be executed with the execute() method. See {{#crossLink "Db_Query/build"}}{{/crossLink}}.
	 * @method getSQL
	 * @param {callable} [$callback=null] If not set, this function returns the generated SQL string.
	 * If it is set, this function calls $callback, passing it the SQL string, and then returns $this, for chainable interface.
	 * @param {boolean} [$template=false]
	 * @return {string|Db_Query} Depends on whether $callback is set or not.
	 * @throws {Exception} This function calls self::build()
	 */
	function getSQL ($callback = null, $template = false)
	{
		if (!$template) {
			if (isset($this->db->dbname)) {
				$this->replacements['{{dbname}}'] = $this->db->dbname;
			}
			$this->replacements['{{prefix}}'] = isset($this->db->prefix)
				? $this->db->prefix
				: '';
		}
		// Replacements such as {{prefix}} belong to the statement's own text, so
		// they are applied before any value goes in: a value that happens to
		// contain "{{prefix}}" stays exactly as it was given.
		$repres = $this->applyReplacements($this->build());
		$named = array();
		$positional = array();
		foreach ($this->parameters as $key => $value) {
			if (!isset($value)) {
				$value2 = "NULL";
			} else if ($value instanceof Db_Expression or !empty($this->dontQuote[$key])) {
				$value2 = $value;
			} else {
				$value2 = $this->reallyConnect()->quote($value);
			}
			if (is_numeric($key) and intval($key) == $key) {
				$positional[intval($key)] = (string)$value2;
			} else {
				$named[(string)$key] = (string)$value2;
			}
		}
		ksort($positional);
		$positional = array_values($positional);
		// One pass over the statement's text: every :name and every ? is filled
		// where it stands, and what has been filled in is never read again.
		// Substituting parameter by parameter re-read earlier values, so a value
		// containing ":name" or "?" had another parameter spliced into it, which
		// broke out of its quotes (an injection whenever the other parameter's
		// value is controlled by someone). :name must end at a non-word
		// character, so :p1 never matches inside :p10; a name with no parameter,
		// and a ? with no value left, stay as they are.
		$next = 0;
		$repres = preg_replace_callback(
			'/:([A-Za-z0-9_]+)|\?/',
			function ($m) use ($named, $positional, &$next) {
				if ($m[0] === '?') {
					return $next < count($positional) ? $positional[$next++] : '?';
				}
				return array_key_exists($m[1], $named) ? $named[$m[1]] : $m[0];
			},
			$repres
		);
		if (isset($callback)) {
			$args = array($repres);
			Q::call($callback, $args);
			return $this;
		}
		return $repres;
	}

	
	/**
	 * Prefix base-table field names in a where-clause array.
	 *
	 * Only rewrites keys that:
	 * - start with a known field name
	 * - are followed by a non-alphanumeric character or end of string
	 *
	 * Examples:
	 *   'title LIKE '  -> 'r0.title LIKE '
	 *   'weight >='    -> 'r0.weight >='
	 *
	 * @method prefixFields
	 * @param {array} $where
	 * @param {string} $prefix e.g. 'r0.'
	 * @param {array} $fieldNames list of valid field names
	 * @return {array}
	 */
	function prefixFields(array $where, $prefix, $fieldNames = null)
	{
		if (!$prefix) {
			return $where;
		}

		$result = array();

		if (!$fieldNames) {
			$callable = array($this->className, 'fieldNames');
			if (is_callable($callable)) {
				$fieldNames = call_user_func($callable);
			} else {
				return $where;
			}
		}

		foreach ($where as $key => $value) {

			if (!is_string($key)) {
				$result[$key] = $value;
				continue;
			}

			$rewritten = false;

			foreach ($fieldNames as $field) {
				$len = strlen($field);

				if (
					strncmp($key, $field, $len) === 0 &&
					(
						strlen($key) === $len ||
						!ctype_alnum($key[$len])
					)
				) {
					$key = $prefix . $key;
					$rewritten = true;
					break;
				}
			}

			$result[$key] = $value;
		}

		return $result;
	}

	/**
	 * Call on an existing SELECT/DELETE/UPDATE query to work with next chunk
	 * using a cursor-style approach that works across many DB adapters, shards, etc.
	 *
	 * This method avoids LIMIT/OFFSET and instead advances through
	 * the result set using a unique, ordered index column.
	 *
	 * Database-agnostic. Requires:
	 * - deterministic ordering
	 * - a unique, monotonic index
	 * 
	 * This method:
	 * - does NOT execute the query
	 * - does NOT change query type
	 * - only mutates WHERE / ORDER / LIMIT clauses
	 *
	 * Caller is responsible for executing the query and deciding
	 * whether to continue based on fetchAll()/rowCount().
	 *
	 * @method nextChunk
	 * @param {Object} [$options]
	 * @param {Number} [$options.chunkSize=100]
	 *   Maximum number of rows to return.
	 * @param {String} [$options.index="id"]
	 *   Cursor column (may be qualified, e.g. "u.id").
	 * @return {array|null}
	 *   Array of rows, or null when exhausted.
	 * @throws {Exception}
	 *   If ORDER BY is incompatible or cursor column missing.
	 */
	public function nextChunk(array $options = array())
	{
		if (!empty($this->chunkDone)) {
			return $this;
		}

		$chunkSize = isset($options['chunkSize'])
			? (int)$options['chunkSize']
			: 100;

		$index = isset($options['index'])
			? (string)$options['index']
			: 'id';

		// Cursor predicate
		if ($this->lastChunkValue !== null) {
			$this->andWhere(array(
				"$index >" => $this->lastChunkValue
			));
		}

		// ORDER BY validation / enforcement
		if (!empty($this->clauses['ORDER BY'])) {

			$order = trim($this->clauses['ORDER BY']);

			if (stripos($order, 'RAND()') !== false) {
				throw new Exception(
					"nextChunk() cannot be used with random ORDER BY"
				);
			}

			$expectedPrefix = preg_quote($index, '#') . '\s+ASC';

			if (!preg_match('#^' . $expectedPrefix . '(\s*,|\s*$)#i', $order)) {
				throw new Exception(
					"ORDER BY must start with '$index ASC' for cursor pagination"
				);
			}

		} else {
			$this->orderBy($index, true);
		}

		// LIMIT (no OFFSET ever)
		$this->limit($chunkSize);

		return $this;
	}

	/**
	 * If cached data already exists on fetchAll and fetchDbRows, ignore it.
	 * @method ignoreCache
	 * @chainable
	 */
	function ignoreCache()
	{
		$this->ignoreCache = true;
		return $this;
	}

	/**
	 * Turn off automatic caching on fetchAll and fetchDbRows.
	 * @method caching
	 * @param {boolean} [$mode=null] Pass false to suppress all caching. Pass true to cache everything. The default is null, which caches everything except empty results.
	 * @return {Db_Query}
	 */
	function caching($mode = null)
	{
		$this->caching = $mode;
		return $this;
	}
	
	/**
	 * @method replaceKeysCompare
	 * @protected
	 * @return {integer}
	 */
	static protected function replaceKeysCompare($a, $b)
	{
		$aIsInteger = (is_numeric($a) and intval($a) == $a);
		$bIsInteger = (is_numeric($b) and intval($b) == $b);
		if ($aIsInteger and !$bIsInteger) {
			return 1;
		}
		if ($bIsInteger and !$aIsInteger) {
			return -1;
		}
		if ($aIsInteger and $bIsInteger) {
			return intval($a) - intval($b);
		}
		return strlen($b)-strlen($a);
	}

	/**
	 * Merges additional replacements over the default replacement array,
	 * which is currently just
	 * @example
	 *      array (
	 *         '{{prefix}}' => $conn['prefix']
	 *      )
	 *
	 * The replacements array is used to replace strings in the SQL before using it. Watch out,
	 * because it may replace more than you want!
	 * @method replace
	 * @param {array} [$replacements=array()] This must be an array.
	 * @return {Db_Query} The current object, for chainable interface.
	 */
	function replace(array $replacements = array())
	{
		$this->replacements = array_merge($this->replacements, $replacements);
		return $this;
	}

	/**
	 * Override which column to base the CASE statements on
	 * @method basedOn
	 * @param {array} [$basedOn=array()] This must be an associative array where the keys are the column names and the values are the column names to base the CASE statements on. If a key is missing, it is assumed that the column name is the same as the basedOn value.
	 * @return {Db_Query} The current object, for chainable interface.
	 */
	function basedOn(array $basedOn = array())
	{
		$this->basedOn = array_merge($this->basedOn, $basedOn);
		return $this;
	}

	/**
	 * Gets a clause from the query
	 * @method getClause
	 * @param {string} $clauseName
	 * @param {boolean} [$withAfter=false]
	 * @return {mixed} If $withAfter is true, returns array($clause, $after) otherwise just returns $clause
	 */
	function getClause($clauseName, $withAfter = false)
	{
		$clause = isset($this->clauses[$clauseName])
			? $this->clauses[$clauseName]
			: '';
		if (!$withAfter) {
			return $clause;
		}
		$after = isset($this->after[$clauseName])
			? $this->after[$clauseName]
			: '';
		return array($clause, $after);
	}

	/**
	 * You can bind more parameters to the query manually using this method.
	 * These parameters are bound in the order they are passed to the query.
	 * Here is an example:
	 * @example
	 * 	$result = $db->select('*', 'foo')
	 * 		->where(array('a' => $a))
	 * 		->andWhere('a = :moo')
	 * 		->bind(array('moo' => $moo))
	 * 		->execute();
	 *
	 * @method bind
	 * @param {array} [$parameters=array()] An associative array of parameters. The query should contain :name,
	 * where :name is a placeholder for the parameter under the key "name".
	 * The parameters will be properly escaped. You can also have the query contain question marks (the binding is
	 * done using PDO), but then the order of the parameters matters.
	 * @return {Db_Query}  The resulting object implementing Db_Query_Interface.
	 * @chainable
	 */
	function bind(array $parameters = array())
	{
		foreach ($parameters as $key => $value) {
			if ($value instanceof Db_Expression) {
				if (is_array($value->parameters)) {
					$this->parameters = array_merge(
						$this->parameters,
						$value->parameters
					);
				}
			} else {
				$this->parameters[$key] = $value;
			}
		}
		return $this;
	}

	/**
	 * @method shutdownFunction
	 * @static
	 */
	static function shutdownFunction()
	{
		$connections = 0;
		foreach (self::$nestedTransactions as $t) {
			if (!empty($t['count'])) {
				++$connections;
			}
		}
		if ($connections) {
			if (class_exists('Q')) {
				Q::log("WARNING: Forgot to resolve transactions on $connections connections."
					. "\nRolling them back:");
				$pdos = array();
				foreach (self::$nestedTransactions as $t) {
					if ($t['pdos']) {
						foreach ($t['pdos'] as $pdo) {
							$found = false;
							foreach ($pdos as $p) {
								if ($p === $pdo) {
									$found = true;
									break;
								}
							}
							if (!$found) {
								$pdos = array();
								try {
									$pdo->rollBack();
								} catch (Exception $e) {}
							}
						}
					}
					Q::log($t['connections']);
					Q::log($t['backtraces']);
				}
			}
		}
	}

	/**
	 * Works with SELECT queries to lock the selected rows.
	 * Use only with MySQL.
	 * @method lock
	 * @param {string} [$type='FOR UPDATE'] Defaults to 'FOR UPDATE', but can also be 'LOCK IN SHARE MODE'
	 * @chainable
	 */
	function lock($type = 'FOR UPDATE') {
		$t = strtoupper($type);
		switch ($t) {
			case 'FOR UPDATE':
			case 'FOR SHARE':           // Postgres / SQLite 3.8+
			case 'LOCK IN SHARE MODE':  // MySQL
				$this->clauses['LOCK'] = "$type";
				break;
			default:
				throw new Exception("Unsupported lock type: $type");
		}
		return $this;
	}

	/**
	 * Begins a transaction right before executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method begin
	 * @param {string|false} [$lockType='FOR UPDATE'] Defaults to 'FOR UPDATE', but can also be 'LOCK IN SHARE MODE'
	 *  or set it to false to avoid adding a "LOCK" clause
	 * @param {string} [$transactionKey=null] Passing a key here makes the system throw an
	 *  exception if the script exits without a corresponding commit by a query with the
	 *  same transactionKey or with "*" as the transactionKey to "resolve" this transaction.
	 * @chainable
	 */
	function begin($lockType = null, $transactionKey = null)
	{
		if (!isset($lockType) or $lockType === true) {
			$lockType = 'FOR UPDATE';
		}
		$this->ignoreCache();
		if ($lockType) {
			$this->lock($lockType);
		}
		if (isset($transactionKey)) {
			$this->transactionKey = $transactionKey;
		}
		$this->clauses["BEGIN"] = "START TRANSACTION";
		return $this;
	}

	/**
	 * Roll back a transaction right after executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method rollback
	 * @param {string} [$criteria=null] Pass this to target the rollback to the right shard.
	 * @chainable
	 */
	function rollback($criteria = null)
	{
		if (!empty($this->clauses["BEGIN"])) {
			throw new Exception("You can't use BEGIN and ROLLBACK in the same query.", -1);
		}
		if (!empty($this->clauses["COMMIT"])) {
			throw new Exception("You can't use COMMIT and ROLLBACK in the same query.", -1);
		}
		$this->clauses["ROLLBACK"] = "ROLLBACK";
		if ($criteria) {
			$this->criteria = $criteria;
		}
		return $this;
	}

	/**
	 * Commits a transaction right after executing this query.
	 * The reason this method is part of the query class is because
	 * you often need the "where" clauses to figure out which database to send it to,
	 * if sharding is being used.
	 * @method commit
	 * @param {string} [$transactionKey=null] Pass a transactionKey here to "resolve" a previously
	 *  executed that began a transaction with ->begin(). This is to guard against forgetting
	 *  to "resolve" a begin() query with a corresponding commit() or rollback() query
	 *  from code that knows about this transactionKey. Passing a transactionKey that doesn't
	 *  match the latest one on the transaction "stack" also generates an error.
	 *  Passing "*" here matches any transaction key that may have been on the top of the stack.
	 * @chainable
	 */
	function commit($transactionKey = null)
	{
		if (!empty($this->clauses["BEGIN"])) {
			throw new Exception("You can't use BEGIN and COMMIT in the same query.", -1);
		}
		if (!empty($this->clauses["ROLLBACK"])) {
			throw new Exception("You can't use COMMIT and ROLLBACK in the same query.", -1);
		}
		$this->ignoreCache();
		$this->clauses["COMMIT"] = "COMMIT";
		if (isset($transactionKey)) {
			$this->transactionKey = $transactionKey;
		}
		return $this;
	}

	/**
	 * Creates a query to select fields from one or more tables.
	 * @method select
	 * @param {string|array} $fields The fields as strings, or array of alias=>field
	 * @param {string|array} [$tables=''] The tables as strings, or array of alias=>table
	 * @param {boolean} [$repeat=false] If $tables is an array, and select() has
	 * already been called with the exact table name and alias
	 * as one of the tables in that array, then
	 * this table is not appended to the tables list if
	 * $repeat is false. Otherwise it is.
	 * This is really just for using in your hooks.
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface.
	 * You can use it to chain the calls together.
	 * @throws {Exception} If $tables is specified incorrectly
	 * @chainable
	 */
	function select ($fields, $tables = '', $repeat = false)
	{
		if ($this->type === Db_Query::TYPE_INSERT) {
			$this->isInsertSelectQuery = true;
		}
		$as = ' '; // was: ' AS ', but now we made it more standard SQL
		if (is_array($fields)) {
			$fields_list = array();
			foreach ($fields as $alias => $column) {
				if ($column instanceof Db_Expression) {
					// Merge expression parameters immediately
					if (!empty($column->parameters)) {
						$this->parameters = array_merge(
							$this->parameters,
							$column->parameters
						);
					}

					$expr = (string)$column;
					$fields_list[] = is_int($alias)
						? $expr
						: "$expr$as$alias";

					continue;
				}

				$fields_list[] = static::column($column)
					. (is_int($alias) ? '' : "$as$alias");
			}
			$fields = implode(', ', $fields_list);
		}
		if (! is_string($fields)) {
			throw new Exception("The fields to select need to be specified correctly.", -1);
		}

		if (empty($this->clauses['SELECT'])) {
			$this->clauses['SELECT'] = $fields;
		} else {
			$this->clauses['SELECT'] .= ", $fields";
		}

		if ($repeat) {
			$prev_tables_list = explode(',', $this->clauses['FROM']);
		}

		if (! empty($tables)) {
			if (is_array($tables)) {
				$tables_list = array();
				foreach ($tables as $alias => $table) {
					if ($table instanceof Db_Expression) {
						$table_string = is_int($alias) ? "($table)" : "($table) $as $alias";
						$this->parameters = array_merge(
							$this->parameters, $table->parameters
						);
					} else {
						$table = static::quotedTable($table);
						$table_string = is_int($alias) ? "$table" : "$table $as $alias";
					}
					if ($repeat and in_array($table_string, $prev_tables_list)) {
						continue;
					}
					$tables_list[] = $table_string;
				}
				$tables = implode(', ', $tables_list);
			} else if ($tables instanceof Db_Expression) {
				if (isset($tables->parameters)) {
					$this->parameters = array_merge(
						$this->parameters, $tables->parameters
					);
				}
				$tables = $tables->expression;
			}
			if (! is_string($tables)) {
				throw new Exception("The tables to select from need to be specified correctly.", -1);
			}
			$tables = static::quotedTable($tables);

			if (empty($this->clauses['FROM'])) {
				$this->clauses['FROM'] = $tables;
			} else {
				$this->clauses['FROM'] .= ", $tables";
			}
		}

		return $this;
	}

	/**
	 * Joins another table to use in the query
	 * @method join
	 * @param {string} $table The name of the table. May also be "name alias".
	 * @param {Db_Expression|array|string} $condition The condition to join on. Thus, JOIN table ON ($condition)
	 * @param {string} [$join_type='INNER'] The string to prepend to JOIN, such as 'INNER' (default), 'LEFT OUTER', etc.
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If JOIN clause does not belong to context or condition specified incorrectly
	 * @chainable
	 */
	function join ($table, $condition, $join_type = 'INNER')
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
			case Db_Query::TYPE_UPDATE:
				break;
			case Db_Query::TYPE_DELETE:
				if (!empty($this->after['FROM'])) {
					break;
				}
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("the JOIN clause does not belong in this context.", - 1);
		}

		static $i = 1;
		if (is_array($condition)) {
			$condition_list = array();
			foreach ($condition as $expr => $value) {
				if (is_array($value)) {
					// a bunch of OR criteria
					$pieces = array();
					foreach ($value as $v) {
						foreach ($v as $a => &$b) {
							$v[$a] = new Db_Expression($b);
						}
						$pieces[] = $this->criteria_internal($v);
					}
					$condition_list[] = implode(' OR ', $pieces);
				} else {
					$condition_list[] = $this->criteria_internal(array($expr => new Db_Expression($value)), $criteria);
				}
			}
			$condition = implode(' AND ', $condition_list);
		} else if ($condition instanceof Db_Expression) {
			if (is_array($condition->parameters)) {
				$this->parameters = array_merge(
					$this->parameters, $condition->parameters
				);
			}
			$condition = (string) $condition;
		}
		if (! is_string($condition)) {
			throw new Exception("The JOIN condition needs to be specified correctly.", -1);
		}

		$table = static::quotedTable($table);
		$join = "$join_type JOIN $table ON ($condition)";

		if (empty($this->clauses['JOIN'])) {
			$this->clauses['JOIN'] = $join;
		} else {
			$this->clauses['JOIN'] .= " \n$join";
		}

		return $this;
	}

	/**
	 * Assign aliases to base tables in the FROM clause.
	 *
	 * This rewrites the FROM clause directly by applying aliases
	 * to one or more base tables. This is primarily used to disambiguate
	 * column references when performing self-joins.
	 *
	 * Semantics:
	 * - Applies ONLY to tables in the FROM clause (not JOINs)
	 * - Aliases are applied literally in SQL (no hidden state)
	 * - Keys may be:
	 *   - table name (string match)
	 *   - numeric index into FROM list
	 *
	 * Examples:
	 *
	 *     ->as(array('streams_related_to' => 'r0'))
	 *
	 *     FROM streams_related_to r0
	 *
	 *     ->as(array(0 => 'r0'))
	 *
	 * @method aliases
	 * @param {array} $aliases
	 *   Map of tableName|index => alias
	 * @return {Db_Query_Mysql}
	 * @chainable
	 * @throws {Exception}
	 */
	function aliases (array $aliases)
	{
		if (empty($this->clauses['FROM'])) {
			throw new Exception("Cannot apply alias before FROM clause is defined.", -1);
		}

		$tables = array_map('trim', explode(',', $this->clauses['FROM']));

		foreach ($aliases as $key => $alias) {

			if (!is_string($alias) || $alias === '') {
				throw new Exception("Alias must be a non-empty string.", -1);
			}

			// Index-based aliasing
			if (is_int($key)) {
				if (!isset($tables[$key])) {
					throw new Exception("FROM table index $key does not exist.", -1);
				}

				$tables[$key] = preg_replace('/\s+\S+$/', '', $tables[$key]) . " $alias";
				continue;
			}

			// Name-based aliasing
			$quotedKey = static::quotedTable($key);
			foreach ($tables as $i => $table) {
				$base = preg_replace('/\s+\S+$/', '', $table);
				if ($base === $key || $base === $quotedKey) {
					$tables[$i] = "$base $alias";
				}
			}
		}

		$this->clauses['FROM'] = implode(', ', $tables);
		return $this;
	}

	/**
	 * Surround the query with "EXISTS()" or "NOT EXISTS()"
	 * to be used as a Db_Expression object
	 * @param {boolean} $shouldExist
	 * @chainable
	 */
	function exists($shouldExist)
	{
		if ($shouldExist) {
			$this->clauses['EXISTS'] = true;
		} else {
			$this->clauses['NOT EXISTS'] = true;
		}
		return $this;
	}

	/**
	 * Adds an IGNORE clause to certain queries
	 * @method ignore
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If WHERE clause does not belong to context
	 */
	function ignore ()
	{
		reset($this->clauses);
		$firstClause = key($this->clauses);
		$this->clauses[$firstClause] = 'IGNORE ' . $this->clauses[$firstClause];
		return $this;
	}

	/**
	 * Adds a WHERE clause to a query
	 * @method where
	 * @param {Db_Expression|array} $criteria An associative array of expression => value pairs.
	 * The values are automatically escaped using the database server, or turned into PDO placeholders for prepared statements
	 * They can also be arrays, in which case they are placed into an expression of the form key IN ('val1', 'val2')
	 * Or, this could be a Db_Expression object.
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If WHERE clause does not belong to context
	 * @chainable
	 */
	function where ($criteria)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
			case Db_Query::TYPE_UPDATE:
			case Db_Query::TYPE_DELETE:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("The WHERE clause does not belong in this context.", -1);
		}
		
		if (!isset($criteria)) {
			return $this;
		}

		// and now, for sharding
		if (is_array($criteria)) {
			$this->criteria = $criteria;
		}

		$criteria = $this->criteria_internal($criteria);
		if (! is_string($criteria)) {
			throw new Exception("The WHERE criteria need to be specified correctly.", - 1);
		}

		if (empty($criteria)) {
			return $this;
		}

		if (empty($this->clauses['WHERE'])) {
			$this->clauses['WHERE'] = "$criteria";
		} else {
			$this->clauses['WHERE'] = '(' . $this->clauses['WHERE'] . ") AND ($criteria)";
		}

		return $this;
	}

	/**
	 * Adds to the WHERE clause, like this:   "... AND (x OR y OR z)",
	 * where x, y and z are the arguments to this function.
	 * @method andWhere
	 * @param {array|Db_Expression|string} $criteria An associative array of expression => value pairs.
	 * The values are automatically escaped using the database server, or turned into PDO placeholders
	 * for prepared statements
	 * They can also be arrays, in which case they are placed into an expression of the form "key IN ('val1', 'val2')"
	 * Or, this could be a Db_Expression object.
	 * @param {array|Db_Expression|string} [$or_criteria=null]
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If WHERE clause does not belong to context
	 * @chainable
	 */
	function andWhere ($criteria, $or_criteria = null)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
			case Db_Query::TYPE_UPDATE:
			case Db_Query::TYPE_DELETE:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("The WHERE clause does not belong in this context.", -1);
		}
		
		if (!isset($criteria)) {
			return $this;
		}

		if (empty($this->clauses['WHERE'])) {
			if (empty($or_criteria)) {
				return $this->where($criteria);
			}
			throw new Exception("Don't call andWhere() when you haven't called where() yet", -1);
		}

		$args = func_get_args();
		$c_arr = array();
		$was_empty = true;
		foreach ($args as $arg) {
			if (!isset($arg)) {
				continue;
			}
			$c = $this->criteria_internal($arg);
			if (! is_string($c)) {
				throw new Exception("The WHERE criteria need to be specified correctly.", -1);
			}
			$c_arr[] = $c;
			if (!empty($c)) {
				$was_empty = false;
			}
		}

		if ($was_empty) {
			return $this;
		}

		// and now, for sharding
		if ($this->shardIndex() and is_array($criteria)) {
			if (empty($this->criteria)) {
				$this->criteria = $criteria;
			} else {
				if (count($args) > 1) {
					throw new Exception("You can't use OR in your WHERE clause when sharding.");
				}
				$this->criteria = array_merge($this->criteria, $criteria);
			}
		}

		$new_criteria = '('.implode(') OR (', $c_arr).')';
		$this->clauses['WHERE'] = '(' . $this->clauses['WHERE'] . ") AND ($new_criteria)";
		return $this;
	}

	/**
	 * Adds to the WHERE clause, like this:   "... OR (x AND y AND z)",
	 * where x, y and z are the arguments to this function.
	 * @method orWhere
	 * @param {array|Db_Expression|string} $criteria An associative array of expression => value pairs.
	 * The values are automatically escaped using the database server, or turned into PDO placeholders for prepared statements
	 * They can also be arrays, in which case they are placed into an expression of the form key IN ('val1', 'val2')
	 * Or, this could be a Db_Expression object.
	 * @param {array|Db_Expressio|string} [$and_criteria=null]
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If WHERE clause does not belong to context
	 * @chainable
	 */
	function orWhere ($criteria, $and_criteria = null)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
			case Db_Query::TYPE_UPDATE:
			case Db_Query::TYPE_DELETE:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("The WHERE clause does not belong in this context.", -1);
		}
		
		if (!isset($criteria)) {
			return $this;
		}

		$args = func_get_args();
		$c_arr = array();
		$was_empty = true;
		foreach ($args as $arg) {
			if (!isset($arg)) {
				continue;
			}
			$c = $this->criteria_internal($arg);
			if (! is_string($c)) {
				throw new Exception("The WHERE criteria need to be specified correctly.", -1);
			}
			if (!empty($c)) {
				$was_empty = false;
			}
			$c_arr[] = $c;
		}
		if ($was_empty) {
			return $this;
		}

		// and now, for sharding
		if ($this->shardIndex() and is_array($criteria) and !empty($this->criteria)) {
			throw new Exception("You can't use OR in your WHERE clause when sharding.");
		}

		$new_criteria = '('.implode(') AND (', $c_arr).')';
		$this->clauses['WHERE'] = '(' . $this->clauses['WHERE'] . ") OR ($new_criteria)";
		return $this;
	}

	/**
	 * This function is specifically for adding criteria to query for sharding purposes.
	 * It doesn't affect the SQL generated for the query.
	 * You can also call this function with an empty set of parameters, to get the current criteria.
	 * @method criteria
	 * @param {array} $criteria An associative array of expression => value pairs.
	 */
	function criteria($criteria = null)
	{
		if (is_array($criteria)) {
			if (empty($this->criteria)) {
				$this->criteria = $criteria;
			} else {
				$this->criteria = array_merge($this->criteria, $criteria);
			}
		}
		return $this->criteria;
	}

	/**
	 * Adds a GROUP BY clause to a query
	 * @method groupBy
	 * @param {Db_Expression|string} $expression
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If GROUP clause does not belong to context
	 * @chainable
	 */
	function groupBy ($expression)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("The GROUP BY clause does not belong in this context.", -1);
		}

		if ($expression instanceof Db_Expression) {
			if (is_array($expression->parameters)) {
				$this->parameters = array_merge(
					$this->parameters, $expression->parameters
				);
			}
			$expression = (string) $expression;
		}
		if (! is_string($expression)) {
			throw new Exception("The GROUP BY expression has to be specified correctly.", -1);
		}

		if (empty($this->clauses['GROUP BY']))
			$this->clauses['GROUP BY'] = "$expression";
		else
			$this->clauses['GROUP BY'] .= ", $expression";
		//if (empty($this->clauses['ORDER BY']))
		//	$this->clauses['ORDER BY'] = "NULL"; // to avoid sorting overhead
		return $this;
	}

	/**
	 * Adds a HAVING clause to a query
	 * @method having
	 * @param {Db_Expression|array} $criteria An associative array of expression => value pairs.
	 * The values are automatically escaped using PDO placeholders. Or, this could be a Db_Expression object.
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If groupBy as not called or criteria is specified incorrectly
	 * @chainable
	 */
	function having ($criteria)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception(
					"The HAVING clause does not belong in this context.",
				-1);
		}
		if (empty($this->clauses['GROUP BY'])) {
			throw new Exception("Don't call having() when you haven't called groupBy() yet", -1);
		}

		$criteria = $this->criteria_internal($criteria);
		if (! is_string($criteria)) {
			throw new Exception("The HAVING criteria need to be specified correctly.", - 1);
		}

		if (empty($this->clauses['HAVING']))
			$this->clauses['HAVING'] = "$criteria";
		else
			$this->clauses['HAVING'] = '(' . $this->clauses['HAVING'] . ") AND ($criteria)";

		return $this;
	}

	/**
	 * Adds an ORDER BY clause to the query
	 * @method orderBy
	 * @param {Db_Expression|string} $expression A string or Db_Expression with the expression to order the results by.
	 *  Can also be "random", in which case you are highly encouraged to call ->ignoreCache() as well to get a new random result every time!
	 * @param {boolean|string} $ascending true/false or "ASC"/"DESC"
	 * @return {Db_Query}  The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If ORDER BY clause does not belong to context
	 * @chainable
	 */

	/**
	 * Whether this adapter can search vectors. Adapters override.
	 * @method vectorsSupported
	 * @return {boolean}
	 */
	function vectorsSupported()
	{
		return false;
	}

	/**
	 * Which distance metrics this engine can actually compute. Adapters
	 * override. Callers can ask before building a query rather than
	 * discovering it from an exception; vectorNearestTo() checks it so the refusal
	 * reads the same on every adapter.
	 * @method vectorMetricsSupported
	 * @return {array}
	 */
	function vectorMetricsSupported()
	{
		return array();
	}

	/**
	 * Throws if the query vector's dimension count disagrees with the column's,
	 * as declared by the generated model's maxDimensions_<column>(). Silent when
	 * the query isn't tied to a model, since the width isn't knowable then.
	 * @method vectorCheckDimensions
	 * @protected
	 */
	protected function vectorCheckDimensions($column, Db_Vector $vector)
	{
		$cls = $this->className;
		if (!$cls or !class_exists($cls)) {
			return;
		}
		$m = 'maxDimensions_' . preg_replace('/[^A-Za-z0-9_]/', '', $column);
		if (!method_exists($cls, $m)) {
			return;
		}
		$row = new $cls();
		$expected = $row->$m();
		if (!$expected) {
			return;
		}
		if ($vector->dimensions() !== $expected) {
			throw new Exception(
				"Db_Query::vectorNearestTo: $cls.$column holds"
				. " {$expected}-dimensional vectors, but the query vector has "
				. $vector->dimensions() . ". The engine would return every row"
				. " with a NULL distance in arbitrary order rather than erroring."
			);
		}
	}

	/**
	 * Builds the SQL expression yielding the distance between a stored vector
	 * column and a query vector. This is the single point where MariaDB's
	 * VEC_DISTANCE_COSINE(), pgvector's <=> operator and sqlite-vec's separate
	 * virtual table diverge. Adapters override it.
	 * @method vectorDistance_expression
	 * @protected
	 * @param {string} $column
	 * @param {Db_Vector} $vector
	 * @return {string}
	 */
	protected function vectorDistance_expression($column, Db_Vector $vector)
	{
		throw new Exception(
			get_class($this) . " does not support vector search"
		);
	}

	/**
	 * Orders the query by similarity to a vector, nearest first.
	 *
	 * The same call works on every adapter that supports vectors:
	 *
	 *   Streams_Stream::select()
	 *       ->where(array('publisherId' => 'Hebrews'))
	 *       ->vectorNearestTo('embedding', Db::vector($embedding), array('limit' => 10))
	 *
	 * Each adapter renders it in its own dialect. Db_Query_Sqlite is the
	 * structural outlier: its vectors live in a separate vec0 virtual table,
	 * so it joins against a KNN subquery instead of adding an ORDER BY.
	 *
	 * @method vectorNearestTo
	 * @param {string} $column The column holding the stored vectors
	 * @param {Db_Vector|array} $vector The query vector
	 * @param {array} [$options=array()]
	 * @param {integer} [$options.limit] Applied as LIMIT. Strongly recommended:
	 *   without it the engine ranks every row in the table.
	 * @param {string} [$options.distanceAs] Also select the distance under this alias
	 * @chainable
	 */
	/**
	 * Alias of vectorNearestTo(). The canonical name is prefixed so every
	 * vector method groups together in autocomplete, but this reads better in
	 * a fluent chain beside where/orderBy/limit. Remove if unwanted.
	 * @method nearestTo
	 * @chainable
	 */
	function nearestTo($column, $vector, $options = array())
	{
		return $this->vectorNearestTo($column, $vector, $options);
	}

	function vectorNearestTo($column, $vector, $options = array())
	{
		if (!($vector instanceof Db_Vector)) {
			$metric = isset($options['metric']) ? $options['metric'] : 'cosine';
			$vector = new Db_Vector($vector, $metric);
		}
		if (!$this->vectorsSupported()) {
			throw new Exception(
				get_class($this) . "::vectorNearestTo: vector search is not available"
				. " on this connection"
			);
		}
		// A dimension mismatch is the worst failure mode these engines have:
		// MariaDB returns every row with distance = NULL, in arbitrary order,
		// and does not error. Catch it when the model knows its dimension count.
		$this->vectorCheckDimensions($column, $vector);

		$metrics = $this->vectorMetricsSupported();
		if ($metrics and !in_array($vector->metric, $metrics)) {
			throw new Exception(
				get_class($this) . "::vectorNearestTo: this adapter supports "
				. implode(' and ', $metrics) . " distance, not '{$vector->metric}'"
			);
		}
		$expression = $this->vectorDistance_expression($column, $vector);
		$this->clauses['ORDER BY'] = empty($this->clauses['ORDER BY'])
			? $expression
			: $this->clauses['ORDER BY'] . ", " . $expression;
		if (!empty($options['distanceAs'])) {
			// A second expression with its own parameter, not a reuse of the
			// ORDER BY one: parameters are substituted positionally, so a name
			// appearing twice leaves the second occurrence unsubstituted.
			$selectExpr = $this->vectorDistance_expression($column, $vector);
			$select = empty($this->clauses['SELECT']) ? '*' : $this->clauses['SELECT'];
			$this->clauses['SELECT'] = $select . ', ' . $selectExpr
				. ' AS ' . $this->column($options['distanceAs']);
		}
		if (isset($options['limit'])) {
			$offset = isset($options['offset']) ? $options['offset'] : null;
			$this->limit($options['limit'], $offset);
		}
		return $this;
	}

	function orderBy($expression, $ascending = true)
	{
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
			case Db_Query::TYPE_UPDATE:
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) break;
			default:
				throw new Exception("The ORDER BY clause does not belong in this context.", -1);
		}

		if ($expression instanceof Db_Expression) {
			if (is_array($expression->parameters)) {
				$this->parameters = array_merge($this->parameters, $expression->parameters);
			}
		}
		$expression = (string) $expression;

		if (!is_string($expression)) {
			throw new Exception("The ORDER BY expression has to be specified correctly.", -1);
		}

		$expression = $this->orderBy_expression($expression, $ascending);

		if (empty($this->clauses['ORDER BY']) || $this->clauses['ORDER BY'] === 'NULL') {
			$this->clauses['ORDER BY'] = $expression;
		} else {
			$this->clauses['ORDER BY'] .= ", $expression";
		}

		return $this;
	}

	/**
	 * Processes ORDER BY expression and handles backend-specific cases like RANDOM()
	 * @method orderBy_expression
	 * @param {string} $expression
	 * @param {boolean|string} $ascending
	 * @return {string} final expression to append
	 */
	protected function orderBy_expression($expression, $ascending)
	{
		$expr = strtoupper($expression);
		if ($expr === 'RANDOM' || $expr === 'RAND()') {
			return 'RANDOM()'; // Default for PostgreSQL and SQLite
		}

		if (is_bool($ascending)) {
			return $expression . ($ascending ? ' ASC' : ' DESC');
		}

		if (is_string($ascending)) {
			$dir = strtoupper($ascending);
			if ($dir === 'ASC' || $dir === 'DESC') {
				return $expression . ' ' . $dir;
			}
		}

		return $expression;
	}


	/**
	 * Adds optional LIMIT and OFFSET clauses to the query
	 * @method limit
	 * @param {integer} $limit A non-negative integer showing how many rows to return
	 * @param {integer} [$offset=null] A non-negative integer showing what row to start the result set with.
	 * @param {integer} [$useDeferredJoin=false] If the offset is not empty and this parameter is true, uses the Deferred JOIN technique to massively speed up queries with large offsets. But it only works if the WHERE clause criteria doesn't use joined tables.
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @throws {Exception} If limit/offset are negative, OFFSET is not alowed in context, LIMIT clause was
	 * specified or clause does not belong to context
	 * @chainable
	 */
	function limit ($limit, $offset = null, $useDeferredJoin = false)
	{
		if (!isset($limit)) {
			return $this;
		}
		if (!is_numeric($limit) or $limit < 0 or floor($limit) != $limit) {
			throw new Exception("the limit must be a non-negative integer");
		}
		if (isset($offset)) {
			if (!is_numeric($offset) or $offset < 0 or floor($offset) != $offset) {
				throw new Exception("the offset must be a non-negative integer");
			}
		}
		switch ($this->type) {
			case Db_Query::TYPE_SELECT:
				break;
			case Db_Query::TYPE_UPDATE:
			case Db_Query::TYPE_DELETE:
				if (isset($offset))
					throw new Exception("the LIMIT clause cannot have an OFFSET in this context");
				break;
			case Db_Query::TYPE_INSERT:
				if ($this->isInsertSelectQuery) {
					break;
				}
			default:
				throw new Exception("The LIMIT clause does not belong in this context.");
		}

		$this->clauses['LIMIT'] = "$limit";
		if (isset($offset)) {
			$this->clauses['LIMIT'] .= " OFFSET $offset";
			$this->useDeferredJoin = $useDeferredJoin;
		}

		return $this;
	}

	/**
	 * Adds a SET clause to an UPDATE statement
	 * @method set
	 * @param {array} $updates An associative array of column => value pairs.
	 * The values are automatically escaped using PDO placeholders.
	 * The value can also be an array of changes, in which case they
	 * would form a CASE WHEN column = {{key}} THEN {{value}}
	 * and if there is a "" key with a corresponding elseValue, 
	 * then it ends with ELSE {{elseValue}}
	 * @return {Db_Query} The resulting object implementing Db_Query_Interface
	 * @chainable
	 */
	function set (array $updates)
	{
		$updates = $this->set_internal($updates);

		if (empty($this->clauses['SET'])) {
			$this->clauses['SET'] = $updates;
		} else {
			$this->clauses['SET'] .= ", $updates";
		}
		return $this;
	}

	/**
	 * Calculates SET clause
	 * @method set_internal
	 * @protected
	 * @param {array} $updates An associative array of column => value pairs.
	 * The values are automatically escaped using PDO placeholders.
	 * @return {string}
	 */
	protected function set_internal ($updates)
	{
		switch ($this->type) {
			case Db_Query::TYPE_UPDATE:
				break;
			default:
				throw new Exception("The SET clause does not belong in this context.", - 1);
		}

		static $i = 1;
		if (is_array($updates)) {
			$updates_list = array();
			foreach ($updates as $field => $value) {
				$column = static::column($field);
				if ($value instanceof Db_Expression) {
					if (is_array($value->parameters)) {
						$this->parameters = array_merge($this->parameters, $value->parameters);
					}
					$updates_list[] = "$column = $value";
				} else if (is_array($value)) {
					$updates_list[] = $this->set_array_internal($column, $value, $i, $field);
				} else {
					$updates_list[] = "$column = :_set_$i";
					$this->parameters["_set_$i"] = $value;
					++ $i;
				}
			}
			if (count($updates_list) > 0)
				$updates = implode(", \n", $updates_list);
			else
				$updates = '';
		}
		if (! is_string($updates)) {
			throw new Exception("The SET updates need to be specified correctly.", - 1);
		}

		return $updates;
	}

	/**
	 * Adds an ON DUPLICATE KEY UPDATE clause to an INSERT statement.
	 * Different database adapters should implement onDuplicateKeyUpdate_internal
	 * @method onDuplicateKeyUpdate
	 * @param {array} $updates An associative array of column => value pairs.
	 * The values are automatically escaped using PDO placeholders.
	 * @return {Db_Query_Mysql} The resulting object implementing Db_Query_Interface
	 * $chainable
	 */
	function onDuplicateKeyUpdate ($updates = array())
	{
		$updates = $this->onDuplicateKeyUpdate_internal($updates);

		if (empty($this->clauses['ON DUPLICATE KEY UPDATE']))
			$this->clauses['ON DUPLICATE KEY UPDATE'] = $updates;
		else
			$this->clauses['ON DUPLICATE KEY UPDATE'] .= ", $updates";
		return $this;
	}

	/**
	 * This function provides an easy way to provide additional clauses to the query.
	 * @method options
	 * @param {array} $options An associative array of key => value pairs, where the key is
	 * the name of the method to call, and the value is the array of arguments.
	 * If the value is not an array, it is wrapped in one.
	 * @chainable
	 */
	function options ($options)
	{
		if (empty($options)) {
			return $this;
		}
		foreach ($options as $key => $value) {
			if ($key !== 'options'
			and is_callable(array($this, $key))) {
				if (!is_array($value)) {
					$value = array($value);
				}
				call_user_func_array(array($this, $key), $value);
			}
		}
		return $this;
	}

	/**
	 * Inserts a custom clause after a particular clause
	 * @method after
	 * @param {string} $after The name of the standard clause to add after, such as FROM or UPDATE
	 * @param {string} $clause The text of the clause to add
	 * @chainable
	 */
	function after($after, $clause)
	{
		if ($clause) {
			$this->after[$after] = isset($this->after[$after])
				? $this->after[$after] . ' ' . $clause
				: $clause;
		}
		return $this;
	}

	/**
	 * Fetches an array of database rows matching the query.
	 * If this exact query has already been executed and
	 * fetchAll() has been called on the Db_Query, and
	 * the return value was cached by the Db_Query class, then
	 * that cached value is returned, unless $this->ignoreCache is true.
	 * Otherwise, the query is executed and fetchAll()
	 * is called on the result.
	 *
	 * See [PDO documentation](http://us2.php.net/manual/en/pdostatement.fetchall.php)
	 * @method fetchAll
	 * @param {enum} $fetch_style=PDO::FETCH_BOTH
	 * @param {enum} $column_index=null
	 * @param {array} $ctor_args=null
	 * @return {array}
	 */
	function fetchAll(
		$fetch_style = PDO::FETCH_BOTH,
		$fetch_argument = null,
		array $ctor_args = array())
	{
		$conn_name = $this->db->connectionName();

		if (empty($conn_name)) {
			$conn_name = 'empty connection name';
		}
		$sql = $this->getSQL();

		if (isset(Db_Query::$cache[$conn_name][$sql]['fetchAll'])
		and !$this->ignoreCache) {
			return Db_Query::$cache[$conn_name][$sql]['fetchAll'];
		}
		$result = $this->execute();
		$arguments = func_get_args();
		$ret = call_user_func_array(array($result, 'fetchAll'), $arguments);

		if ($this->caching === true
		or ($this->caching === null and !empty($ret))) {
			if (Db::allowCaching()) {
				// cache the result of executing this particular SQL on this db connection
				Db_Query::$cache[$conn_name][$sql]['fetchAll'] = $ret;
			}
		}
		return $ret;
	}

	/**
	 * Fetches an array of database rows matching the query.
	 * If this exact query has already been executed and
	 * fetchAll() has been called on the Db_Query, and
	 * the return value was cached by the Db_Query class, then
	 * that cached value is returned, unless $this->ignoreCache is true.
	 * Otherwise, the query is executed and fetchAll() is called on the result.
	 * @param {string} [$fields_prefix=''] This is the prefix, if any, to strip out when fetching the rows.
	 * @param {string} [$by_field=null] A field name to index the array by.
	 *  If the field's value is NULL in a given row, that row is just appended
	 *  in the usual way to the array.
	 * @return {array}
	 */
	function fetchArray(
		$fields_prefix = '',
		$by_field = null)
	{
		$conn_name = $this->db->connectionName();

		if (empty($conn_name)) {
			$conn_name = 'empty connection name';
		}
		$sql = $this->getSQL();

		if (isset(Db_Query::$cache[$conn_name][$sql]['fetchArray'][$by_field])
		and !$this->ignoreCache) {
			return Db_Query::$cache[$conn_name][$sql]['fetchArray'][$by_field];
		}
		$result = $this->execute();
		$arguments = func_get_args();
		$ret = call_user_func_array(array($result, 'fetchArray'), $arguments);

		if ($this->caching === true
		or ($this->caching === null and !empty($ret))) {
			if (Db::allowCaching()) {
				// cache the result of executing this particular SQL on this db connection
				Db_Query::$cache[$conn_name][$sql]['fetchArray'][$by_field] = $ret;
			}
		}
		return $ret;
	}

	/**
	 * Fetches an array of Db_Row objects (possibly extended).
	 * If this exact query has already been executed and
	 * fetchAll() has been called on the Db_Query, and
	 * the return value was cached by the Db_Query class, then
	 * that cached value is returned.
	 * Otherwise, the query is executed and fetchDbRows() is called on the result.
	 * @method fetchDbRows
	 * @param {string} [$class_name=null]  The name of the class to instantiate and fill objects from.
	 * Must extend Db_Row. Defaults to $this->className
	 * @param {string} [$fields_prefix=''] This is the prefix, if any, to strip out when fetching the rows.
	 * @param {string} [$by_field=null] A field name to index the array by.
	 * If the field's value is NULL in a given row, that row is just appended
	 * in the usual way to the array.
	 * @return {array}
	 */
	function fetchDbRows(
		$class_name = null,
		$fields_prefix = '',
		$by_field = null)
	{
		if (empty($conn_name)) {
			$conn_name = $this->db->connectionName();
		}
		if (empty($conn_name)) {
			$conn_name = 'empty connection name';
		}
		$sql = $this->getSQL();
		$key = $by_field . $fields_prefix;
		if (isset(Db_Query::$cache[$conn_name][$sql]['fetchDbRows'][$key])
		and !$this->ignoreCache) {
			return Db_Query::$cache[$conn_name][$sql]['fetchDbRows'][$key];
		}
		$ret = $this->execute()->fetchDbRows($class_name, $fields_prefix, $by_field);
		if ($this->caching === true
		or ($this->caching === null and !empty($ret))) {
			if (Db::allowCaching()) {
				// cache the result of executing this particular SQL on this db connection
				Db_Query::$cache[$conn_name][$sql]['fetchDbRows'][$key] = $ret;
			}
		}
		return $ret;
	}

	/**
	 * Fetches one Db_Row object (possibly extended).
	 * You can pass a prefix to strip from the field names.
	 * It will also filter the result.
	 * @method fetchDbRow
	 * @param {string} [$class_name=null] The name of the class to instantiate and fill objects from.
	 * Must extend Db_Row. Defaults to $this->query->className
	 * @param {string} [$fields_prefix=''] This is the prefix, if any, to strip out when fetching the rows.
	 * @return {DbRow|boolean} Returns false if no row, otherwise returns an object of type $class_name
	 */
	function fetchDbRow(
		$class_name = null,
		$fields_prefix = '')
	{
		$rows = $this->fetchDbRows($class_name, $fields_prefix);
		if (empty($rows)) {
			return null;
		}
		return reset($rows);
	}

	/**
	 * Sets context
	 * @method setContext
	 * @param {callable} $callback
	 * @param {array} [$args=array()]
	 */
	function setContext(
		$callback,
		$args = array())
	{
		$this->context = @compact('callback', 'args');
	}

	/**
	 * Can only be called if this is a query returned
	 * from a function that was supposed to execute it, but the user
	 * requested a chance to modify it.
	 * For example, Db_Row->getRelated and Db_Row->retrieve.
	 * After calling a chain of methods, call the resume() method
	 * to complete the original function and return the result.
	 * @method resume
	 */
	function resume()
	{
		if (empty($this->context['callback'])) {
			throw new Exception("Context is empty. Db_Query->resume() can only be called on an intermediate query.", -1);
		}
		$callback = $this->context['callback'];
		if (is_array($callback)) {
			$callback[1] .= '_resume';
		} else {
			$callback .= '_resume';
		}
		$args = empty($this->context['args']) ? array() : $this->context['args'];
		$args[] = $this;
		return call_user_func_array($callback, $args);
	}

	/**
	 * Quotes a column name, possibly qualified with table name.
	 * If the column is a Db_Expression, it is returned as is.
	 * @method column
	 * @static
	 * @param {Db_Expression|string} $column
	 * @return {Db_Expression|string}
	 */
	static function column($column)
	{
		if ($column instanceof Db_Expression) {
			return $column;
		}
		$len = strlen($column);
		$part = $column;
		$pos = false;
		for ($i=0; $i<$len; ++$i) {
			$c = $column[$i];
			if ($c !== '.'
			and $c !== '_'
			and $c !== '-'
			and $c !== '$'
			and ($c < 'a' or $c > 'z')
			and ($c < 'A' or $c > 'Z')
			and ($c < '0' or $c > '9')) {
				$pos = $i;
				$part = substr($column, 0, $pos);
				break;
			}
		}
		$parts = explode('.', $part);
		$quoted = array();
		foreach ($parts as $p) {
			$quoted[] = static::quoted($p);
		}
		return implode('.', $quoted) . ($pos ? substr($column, $pos) : '');
	}

	static function quoted($identifier) {
		return '"' . str_replace('"', '""', $identifier) . '"'; // ANSI default, override per adapter
	}

	/**
	 * Quotes $expression if it is a bare identifier, and otherwise returns it
	 * untouched.
	 * @method quotedIfBare
	 * @static
	 * @param {string} $expression
	 * @return {string}
	 */
	static function quotedIfBare($expression)
	{
		return preg_match('/^[A-Za-z0-9_$-]+$/', $expression)
			? static::quoted($expression)
			: $expression;
	}

	/**
	 * Quotes a table reference of the form "name", "dbname.name", or either of
	 * those followed by an alias, and returns anything else untouched.
	 *
	 * Generated Base_* classes build their table reference by concatenation --
	 * $db->dbName().'.'.$table_name.$alias -- so a database name that is not a
	 * bare identifier (a hyphen, a reserved word) produced invalid SQL:
	 *
	 *     SELECT identifier, userId FROM my-app.users_identify WHERE ...
	 *
	 * Only the leading run of bare, dot-separated identifiers is quoted, and
	 * only when the whole expression is one of those optionally followed by
	 * whitespace and an alias. A subquery, a comma-separated list, an
	 * already-quoted name, or anything else carrying punctuation is returned
	 * exactly as it came in -- including the "{{dbname}}.{{prefix}}x" token
	 * form, which applyReplacements() quotes instead.
	 * @method quotedTable
	 * @static
	 * @param {string|Db_Expression} $expression
	 * @return {string|Db_Expression}
	 */
	static function quotedTable($expression)
	{
		if (!is_string($expression)) {
			return $expression;
		}
		if (!preg_match(
			'/^([A-Za-z0-9_$-]+(?:\.[A-Za-z0-9_$-]+)*)(\s[\s\S]*)?$/',
			$expression, $matches
		)) {
			return $expression;
		}
		$parts = explode('.', $matches[1]);
		foreach ($parts as $i => $part) {
			$parts[$i] = static::quoted($part);
		}
		return implode('.', $parts)
			. (isset($matches[2]) ? $matches[2] : '');
	}

	/**
	 * Substitutes {{dbname}}, {{prefix}} and the other replacements into
	 * generated SQL. A table reference of the shape "{{dbname}}.{{prefix}}base"
	 * is two bare identifiers, so both halves are quoted here.
	 *
	 * The values in $this->replacements are deliberately left unquoted: the
	 * sharding code substitutes them into a table name and compares the result
	 * against the dbTable it sends to node.js.
	 * @method applyReplacements
	 * @protected
	 * @param {string} $sql
	 * @return {string}
	 */
	protected function applyReplacements($sql)
	{
		if (isset($this->replacements['{{dbname}}'])) {
			$dbname = $this->replacements['{{dbname}}'];
			if (isset($this->replacements['{{prefix}}'])) {
				$prefix = $this->replacements['{{prefix}}'];
				$class = get_called_class();
				$sql = preg_replace_callback(
					'/\{\{dbname\}\}\.\{\{prefix\}\}([A-Za-z0-9_$]+)/',
					function ($m) use ($dbname, $prefix, $class) {
						return call_user_func(array($class, 'quotedIfBare'), $dbname)
							. '.' . call_user_func(
								array($class, 'quotedIfBare'), $prefix.$m[1]
							);
					},
					$sql
				);
			}
			$sql = str_replace(
				'{{dbname}}.', static::quotedIfBare($dbname).'.', $sql
			);
		}
		foreach ($this->replacements as $k => $v) {
			$sql = str_replace($k, $v, $sql);
		}
		return $sql;
	}

	/**
	 * Return a Db_Expression for the lesser of two values.
	 * MySQL uses LEAST(); SQLite uses MIN() — adapters override this.
	 * @method least
	 * @static
	 * @param {string|Db_Expression} $a
	 * @param {string|Db_Expression} $b
	 * @return {Db_Expression}
	 */
	static function least($a, $b)
	{
		return new Db_Expression("LEAST($a, $b)");
	}

	/**
	 * Return a Db_Expression for the greater of two values.
	 * MySQL uses GREATEST(); SQLite uses MAX() — adapters override this.
	 * @method greatest
	 * @static
	 * @param {string|Db_Expression} $a
	 * @param {string|Db_Expression} $b
	 * @return {Db_Expression}
	 */
	static function greatest($a, $b)
	{
		return new Db_Expression("GREATEST($a, $b)");
	}

	/**
	 * Builds the query from the clauses
	 * @method build
	 * @return {string} The SQL query built according to defined clauses
	 * @throws {Exception} Exception is thrown in case mandatory clause is missing
	 */
	function build ()
	{
		$where = $orderBy = $limit = null;
		if ($this->type !== Db_Query::TYPE_RAW) {
			$where = $this->build_where();
			$orderBy = $this->build_orderBy();
			$limit = $this->build_limit();
		}

		$joinClauses = $this->build_join($where, $orderBy, $limit);

		switch ($this->type) {
			case Db_Query::TYPE_RAW:
				return $this->build_raw();

			case Db_Query::TYPE_INSERT:
				if (empty($this->clauses['SELECT'])) {
					return $this->build_insertQuery($joinClauses, $where, $orderBy, $limit);
				}
				return $this->build_insertSelectQuery($joinClauses, $where, $orderBy, $limit);

			case Db_Query::TYPE_SELECT:
				return $this->build_selectQuery($joinClauses, $where, $orderBy, $limit);

			case Db_Query::TYPE_UPDATE:
				return $this->build_updateQuery(
					$joinClauses, 
					isset($where) ? $where : '', 
					isset($orderBy) ? $orderBy : '', 
					isset($limit) ? $limit : '', 
				);

			case Db_Query::TYPE_DELETE:
				return $this->build_deleteQuery(
					$joinClauses, 
					isset($where) ? $where : '', 
					isset($orderBy) ? $orderBy : '', 
					isset($limit) ? $limit : '', 
				);

			default:
				throw new Exception("Unknown query type: " . $this->type);
		}
	}

	protected function build_raw() {
		return isset($this->clauses['RAW']) ? $this->clauses['RAW'] : '';
	}

	protected function build_insertQuery($joinClauses, $where, $orderBy, $limit) {
		$into = $this->build_into();
		return $this->build_insert($into);
	}

	protected function build_insertSelectQuery($joinClauses, $where, $orderBy, $limit) {
		$q = "INSERT INTO " . $this->build_into() . "\n";
		$q2 = $this->build_select($joinClauses, $where, $orderBy, $limit);

		if (!empty($this->clauses['EXISTS'])) {
			$q2 = "EXISTS(\n$q2\n)";
		} else if (!empty($this->clauses['NOT EXISTS'])) {
			$q2 = "NOT EXISTS(\n$q2\n)";
		}
		$q .= $q2;
		$q .= $this->build_onDuplicateKeyUpdate();
		return $q;
	}

	protected function build_selectQuery($joinClauses, $where, $orderBy, $limit) {
		$q = $this->build_select($joinClauses, $where, $orderBy, $limit);

		if (!empty($this->clauses['EXISTS'])) {
			return "EXISTS(\n$q\n)";
		}
		if (!empty($this->clauses['NOT EXISTS'])) {
			return "NOT EXISTS(\n$q\n)";
		}
		return $q;
	}

	protected function build_updateQuery($joinClauses, $where, $orderBy, $limit) {
		return $this->build_update($joinClauses);
	}

	protected function build_deleteQuery($joinClauses, $where, $orderBy, $limit) {
		return $this->build_delete($joinClauses, $where, $limit);
	}

	protected function build_onDuplicateKeyUpdate() {
		throw new Q_Exception_MethodNotSupported(array('method' => 'build_onDuplicateKeyUpdate'));
	}

	protected function build_where() {
		$where = empty($this->clauses['WHERE']) ? '' : "\nWHERE ".$this->clauses['WHERE'];
		$where .= !isset($this->after['WHERE']) ? '' : "\n".$this->after['WHERE'];
		return $where;
	}

	protected function build_orderBy() {
		$orderBy = empty($this->clauses['ORDER BY']) ? '' : "\nORDER BY " . $this->clauses['ORDER BY'];
		$orderBy .= !isset($this->after['ORDER BY']) ? '' : "\n".$this->after['ORDER BY'];
		return $orderBy;
	}

	protected function build_limit() {
		// NOT empty(): the clause holds the string "0" for limit(0), and
		// empty("0") is true in PHP -- so LIMIT 0 was dropped and the query
		// returned every row instead of none. A computed limit that lands on
		// zero would dump the whole table.
		$limit = (!isset($this->clauses['LIMIT']) or $this->clauses['LIMIT'] === '')
			? '' : "\n LIMIT ".$this->clauses['LIMIT'];
		$limit .= !isset($this->after['LIMIT']) ? '' : "\n".$this->after['LIMIT'];
		return $limit;
	}

	protected function build_join(&$where, $orderBy, &$limit) {
		$joinClauses = isset($this->clauses['JOIN']) ? $this->clauses['JOIN'] : '';
		if ($this->useDeferredJoin and $this->className) {
			$className = $this->className;
			$row = new $className();
			$table = call_user_func([$className, 'table']);
			$pk = implode(', ', $row->getPrimaryKey());
			$subquery = "  SELECT $pk FROM $table$where$orderBy$limit";
			$joinClauses = "INNER JOIN (\n$subquery\n) Db_deferredJoinDerivedTable USING($pk)" . $joinClauses;
			$where = '';
			$limit = '';
		}
		return $joinClauses;
	}

	protected function build_into() {
		if (empty($this->clauses['INTO']))
			throw new Exception("missing INTO clause in DB query.", -2);
		$into = empty($this->clauses['INTO']) ? '' : $this->clauses['INTO'];
		$into .= !isset($this->after['INTO']) ? '' : $this->after['INTO'];
		return $into;
	}

	protected function build_insert($into) {
		$values       = $this->build_insert_values();
		$afterValues  = $this->build_insert_afterValues();
		$onDuplicate  = $this->build_insert_onDuplicateKeyUpdate();

		return "INSERT INTO $into \nVALUES ( $values ) $afterValues$onDuplicate";
	}

	protected function build_insert_values() {
		if (!isset($this->clauses['VALUES'])) {
			throw new Exception("Missing VALUES clause in DB query.", -3);
		}
		return $this->clauses['VALUES'];
	}

	protected function build_insert_afterValues() {
		return !isset($this->after['VALUES']) ? '' : "\n" . $this->after['VALUES'];
	}

	protected function build_insert_onDuplicateKeyUpdate() {
		throw new Q_Exception_MethodNotSupported(array('method' => 'build_onDuplicateKeyUpdate'));
	}

	protected function build_select($joinClauses, $where, $orderBy, $limit) {
		$select   = $this->build_select_select();
		$from     = $this->build_select_from();
		$join     = $this->build_select_join($joinClauses);
		$groupBy  = $this->build_select_groupBy();
		$having   = $this->build_select_having();
		$lock     = $this->build_select_lock();

		return "SELECT $select$from$join$where $groupBy $having $orderBy $limit $lock";
	}

	protected function build_select_select() {
		$select = empty($this->clauses['SELECT']) ? '*' : $this->clauses['SELECT'];
		$select .= !isset($this->after['SELECT']) ? '' : $this->after['SELECT'];
		return $select;
	}

	protected function build_select_from() {
		if (!isset($this->clauses['FROM'])) {
			throw new Exception("missing FROM clause in DB query.", -1);
		}
		$from = empty($this->clauses['FROM']) ? '' : "\nFROM " . $this->clauses['FROM'];
		$from .= !isset($this->after['FROM']) ? '' : "\n" . $this->after['FROM'];
		return $from;
	}

	protected function build_select_join($joinClauses) {
		$join = empty($joinClauses) ? '' : "\n" . $joinClauses;
		$join .= !isset($this->after['JOIN']) ? '' : "\n" . $this->after['JOIN'];
		return $join;
	}

	protected function build_select_groupBy() {
		$groupBy = empty($this->clauses['GROUP BY']) ? '' : "\nGROUP BY " . $this->clauses['GROUP BY'];
		$groupBy .= !isset($this->after['GROUP BY']) ? '' : "\n" . $this->after['GROUP BY'];
		return $groupBy;
	}

	protected function build_select_having() {
		$having = empty($this->clauses['HAVING']) ? '' : "\nHAVING " . $this->clauses['HAVING'];
		$having .= !isset($this->after['HAVING']) ? '' : "\n" . $this->after['HAVING'];
		return $having;
	}

	protected function build_select_lock() {
		$lock = empty($this->clauses['LOCK']) ? '' : "\n" . $this->clauses['LOCK'];
		$lock .= !isset($this->after['LOCK']) ? '' : "\n" . $this->after['LOCK'];
		return $lock;
	}


	protected function build_update($joinClauses) {
		if (empty($this->clauses['UPDATE']))
			throw new Exception("Missing UPDATE tables clause in DB query.", -2);
		$update = $this->clauses['UPDATE'];
		$update .= !isset($this->after['UPDATE']) ? '' : "\n".$this->after['UPDATE'];
		if (empty($this->clauses['SET']))
			throw new Exception("missing SET clause in DB query.", -3);
		$set = empty($this->clauses['SET']) ? '' : "\nSET ".$this->clauses['SET'];
		$set .= !isset($this->after['SET']) ? '' : "\n".$this->after['SET'];
		$join = empty($joinClauses) ? '' : "\n".$joinClauses;
		$join .= !isset($this->after['JOIN']) ? '' : "\n".$this->after['JOIN'];
		$where = empty($this->clauses['WHERE']) ? '' : "\nWHERE ".$this->clauses['WHERE'];
		$where .= !isset($this->after['WHERE']) ? '' : "\n".$this->after['WHERE'];
		// NOT empty(): the clause holds the string "0" for limit(0), and
		// empty("0") is true in PHP -- so LIMIT 0 was dropped and the query
		// returned every row instead of none. A computed limit that lands on
		// zero would dump the whole table.
		$limit = (!isset($this->clauses['LIMIT']) or $this->clauses['LIMIT'] === '')
			? '' : "\n LIMIT ".$this->clauses['LIMIT'];
		$limit .= !isset($this->after['LIMIT']) ? '' : "\n".$this->after['LIMIT'];
		return "UPDATE $update$join$set$where$limit";
	}

	protected function build_delete($joinClauses, $where, $limit) {
		if (empty($this->clauses['FROM']))
			throw new Exception("missing FROM clause in DB query.", -2);
		$from = "FROM ".$this->clauses['FROM'];
		$from .= !isset($this->after['FROM']) ? '' : $this->after['FROM'];
		$join = empty($joinClauses) ? '' : "\n".$joinClauses;
		$join .= !isset($this->after['JOIN']) ? '' : "\n".$this->after['JOIN'];
		return "DELETE $from$join$where$limit";
	}

	/**
	 * Executes a query against the database and returns the result set.
	 * @method execute
	 * @param {boolean} [$prepareStatement=false] If true, a PDO statement will be prepared
	 * from the query before it is executed. It is also saved for future invocations to use.
	 * Do this only if the statement will be executed many times with
	 * different parameters. Basically you would use ->bind(...) between
	 * invocations of ->execute().
	 * @param {array|string} [$shards] You can pass a shard name here, or a
	 *  numerically indexed array of shard names, or an associative array
	 *  where the keys are shard names and the values are the query to execute.
	 *  This will bypass the usual sharding algorithm.
	 * @return {Db_Result} The Db_Result object containing the PDO statement that resulted from the query.
	 */
	function execute($prepareStatement = false, $shards = null)
	{
		// Convert any Db_Vector bound as a column value into this engine's wire
		// form before anything touches PDO. Db_Row::save() puts the Db_Vector
		// straight into the query parameters, and without this MariaDB sees a
		// plain '[0.1,...]' string and rejects it as an invalid vector value.
		$this->vectorParametersPrepare();
		// A write invalidates any cached reads of the tables it touches.
		// Without this the static result cache is never cleared, so a
		// write followed by a read of the same rows in one process returns
		// the pre-write data, with no error. Scoped to the affected tables
		// rather than the whole connection so read-heavy paths keep their
		// cache. Set Db::allowCaching(false) to opt out of caching entirely.
		$this->cacheClearForWrite();
		if (class_exists('Q')) {
			/**
			 * @event Db/query/execute {before}
			 * @param {Db_Query_Mysql} query
			 * @return {Db_Result}
			 */
			$result = Q::event('Db/query/execute', array('query' => $this), 'before');
		}
		if (isset($result)) {
			return $result;
		}

		$stmts = array();
		unset($this->replacements['{{dbname}}']);
		unset($this->replacements['{{prefix}}']);
		$this->startedTime = Db::milliseconds(true);

		if ($prepareStatement) {
			$this->execute_prepareStatement();
		}

		$sql_template = $this->getSQL(null, true);
		$queries = $this->execute_prepareStatementsForShards($shards);
		$connection = $this->db->connectionName();

		if (!empty($queries["*"])) {
			$shardNames = Q_Config::get(
				'Db', 'connections', $connection, 'shards', array('' => '')
			);
			$q = $queries["*"];
			foreach ($shardNames as $k => $v) {
				$queries[$k] = $q;
			}
			unset($queries['*']);
		}

		foreach ($queries as $shardName => $query) {
			try {
				$stmt = $this->execute_query($query, $prepareStatement, $shardName, $sql_template, $connection);
				if (isset($stmt)) {
					$stmts[] = $stmt;
				}
			} catch (Exception $exception) {
				$this->execute_handleException($query, $queries, $sql_template, $exception);
			}
		}

		$this->endedTime = Db::milliseconds(true);
		$sql = $this->getSQL();

		$this->signalMissingIndex($sql, $shardName);

		if (class_exists('Q')) {
			/**
			 * @event Db/query/execute {after}
			 * @param {Db_Query_Mysql} query
			 * @param {array} queries
			 * @param {string} sql
			 */
			Q::event('Db/query/execute', @compact('query', 'queries', 'sql'), 'after');
		}

		return new Db_Result($stmts, $this);
	}

	protected function execute_prepareStatement()
	{
		if (!isset($this->statement)) {
			if ($q = $this->build()) {
				$pdo = $this->reallyConnect();
				$this->statement = $pdo->prepare($q);
				if ($this->statement === false) {
					$sql = $this->getSQL();
					if (!class_exists('Q_Exception_DbQuery')) {
						throw new Exception("query could not be prepared [query was: $sql]", -1);
					}
					throw new Q_Exception_DbQuery(array(
						'sql' => $sql,
						'msg' => 'query could not be prepared'
					));
				}
			}
		}
		foreach ($this->parameters as $key => $value) {
			$this->statement->bindValue($key, $value);
		}
	}

	protected function execute_prepareStatementsForShards($shards)
	{
		if (isset($shards)) {
			if (is_string($shards)) {
				$shards = array($shards);
			}
			if (Db::isAssociative($shards)) {
				return $shards;
			}
			return array_fill_keys($shards, $this);
		}
		return $this->shard();
	}

	/**
	 * Executes the query on a specific MySQL shard.
	 *
	 * @param Db_Query $query
	 * @param bool $prepareStatement
	 * @param string $shardName
	 * @param string $sql_template
	 * @param string $connection
	 * @return mixed PDOStatement|true|null
	 */
	protected function execute_query($query, $prepareStatement, $shardName, $sql_template, $connection)
	{
		$pdo = $this->execute_query_connectAndInitialize($query, $shardName, $connection);
		$sql = $query->getSQL();
		$stmt = null;

		try {
			$this->execute_query_beginTransactionIfNeeded($query, $pdo, $connection, $shardName);

			if ($query->type !== Db_Query::TYPE_ROLLBACK) {
				$stmt = $prepareStatement
					? $this->execute_query_executePreparedStatement($query, $sql, $shardName)
					: ($sql ? $pdo->query($sql) : true);

				$this->execute_query_commitTransactionIfNeeded($query, $pdo, $stmt);
			}
		} catch (Exception $e) {
			$this->execute_query_rollbackOnError($pdo);
			throw $e;
		}

		$query->nestedTransactionCount = $this->execute_query_getNestedTransactionCount($pdo);
		$this->execute_query_logShardSplitIfApplicable($query, $shardName, $sql_template, $pdo, $connection);
		$query->endedTime = Db::milliseconds(true);

		return isset($stmt) ? $stmt : null;
	}

	/**
	 * Connects to the shard and initializes timezone and transaction tracking.
	 */
	protected function execute_query_connectAndInitialize($query, $shardName, $connection)
	{
		$shardInfo = null;
		$pdo = $query->reallyConnect($shardName, $shardInfo);
		$dsn = $shardInfo['dsn'];

		if (empty(self::$setTimezoneDone[$dsn])) {
			self::$setTimezoneDone[$dsn] = true;
			$query->db->setTimezone();
		}

		if (!isset(self::$nestedTransactions[$dsn])) {
			self::$nestedTransactions[$dsn] = array(
				'count' => 0,
				'keys' => array(),
				'connections' => array(),
				'backtraces' => array(),
				'shardNames' => array(),
				'pdos' => array()
			);
		}

		$query->startedTime = Db::milliseconds(true);
		return $pdo;
	}

	/**
	 * Begins a transaction if the query includes BEGIN or handles rollback.
	 */
	protected function execute_query_beginTransactionIfNeeded($query, $pdo, $connection, $shardName)
	{
		$dsn = spl_object_hash($pdo);
		$nt = &self::$nestedTransactions[$dsn];

		if (!empty($query->clauses["BEGIN"])) {
			$nt['keys'][] = isset($query->transactionKey) ? $query->transactionKey : null;
			$nt['connections'][] = $connection;
			$nt['shardNames'][] = $shardName;
			$nt['pdos'][] = $pdo;
			if (Db_Query::$backtracesOnExceptions) {
				$nt['backtraces'][] = Q::b();
			}
			if (++$nt['count'] === 1) {
				$pdo->beginTransaction();
				if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
					// A deferred transaction which reads and then writes fails at once
					// with "database is locked" if someone else wrote in between.
					// Take the write lock up front, so that it waits its turn instead.
					$pdo->exec('ROLLBACK; BEGIN IMMEDIATE');
				}
			}
		} elseif (!empty($query->clauses["ROLLBACK"])) {
			$pdo->rollBack();
			$nt['count'] = 0;
			$nt['keys'] = $nt['shardNames'] = $nt['pdos'] = array();
		}
	}

	/**
	 * Executes a prepared statement.
	 */
	protected function execute_query_executePreparedStatement($query, $sql, $shardName)
	{
		try {
			$query->statement->execute();
			return $query->statement;
		} catch (Exception $e) {
			if (!class_exists('Q_Exception_DbQuery')) {
				throw new Exception($e->getMessage() . " [query was: $sql]", -1);
			}
			throw new Q_Exception_DbQuery([
				'shardName' => $shardName,
				'query' => $query,
				'sql' => $sql,
				'msg' => $e->getMessage()
			]);
		}
	}

	/**
	 * Commits a transaction if needed, with error and key validation.
	 */
	protected function execute_query_commitTransactionIfNeeded($query, $pdo, $stmt)
	{
		$dsn = spl_object_hash($pdo);
		$nt = &self::$nestedTransactions[$dsn];

		if (!empty($query->clauses["COMMIT"]) && $nt['count']) {
			if (!$stmt || ($stmt !== true && !in_array(substr($stmt->errorCode(), 0, 2), ['00', '01']))) {
				$err = $pdo->errorInfo();
				throw new Exception($err[0], $err[1]);
			}

			$lastKey = array_pop($nt['keys']);
			if ($lastKey && $query->transactionKey !== $lastKey && $query->transactionKey !== '*') {
				if (class_exists('Q')) {
					Q::log("WARNING: Forgot to resolve transactions via commit or rollback");
					foreach (self::$nestedTransactions as $t) {
						Q::log($t['connections']);
						if (Db_Query::$backtracesOnExceptions) {
							Q::log($t['backtraces']);
						}
					}
				}
				throw new Exception("forgot to resolve transaction with key $lastKey");
			}

			array_pop($nt['shardNames']);
			array_pop($nt['pdos']);
			array_pop($nt['connections']);
			if (Db_Query::$backtracesOnExceptions) {
				array_pop($nt['backtraces']);
			}

			if (--$nt['count'] === 0) {
				$pdo->commit();
			}
		}
	}

	/**
	 * Rolls back on error and clears transaction state.
	 */
	protected function execute_query_rollbackOnError($pdo)
	{
		$dsn = spl_object_hash($pdo);
		$nt = &self::$nestedTransactions[$dsn];

		if ($nt['count']) {
			$pdo->rollBack();
			$nt['count'] = 0;
			$nt['keys'] = $nt['shardNames'] = $nt['pdos'] = array();
		}
	}

	/**
	 * Returns the current nested transaction count for this connection.
	 */
	protected function execute_query_getNestedTransactionCount($pdo)
	{
		$dsn = spl_object_hash($pdo);
		return isset(self::$nestedTransactions[$dsn]['count'])
			? self::$nestedTransactions[$dsn]['count']
			: 0;
	}

	/**
	 * Logs shard-related SQL statements to the node if part of an upcoming split.
	 */
	protected function execute_query_logShardSplitIfApplicable($query, $shardName, $sql_template, $pdo, $connection)
	{
		if (!class_exists('Q')) return;

		$upcoming = Q_Config::get('Db', 'upcoming', $connection, false);
		if (!$upcoming || $shardName !== $upcoming['shard']) return;
		if ($query->type === Db_Query::TYPE_SELECT) return;

		$table = $query->table;
		foreach ($query->replacements as $k => $v) {
			$table = str_replace($k, $v, $table);
		}
		if ($table !== $upcoming['dbTable']) return;

		$timestamp = $pdo->query("SELECT CURRENT_TIMESTAMP")->fetchColumn();
		if (!$timestamp) $timestamp = date("Y-m-d H:i:s");

		$sql_template = str_replace('CURRENT_TIMESTAMP', "'$timestamp'", $sql_template);
		$transaction = !empty($query->clauses['COMMIT']) ? 'COMMIT' :
			(!empty($query->clauses['BEGIN']) ? 'START TRANSACTION' :
			(!empty($query->clauses['ROLLBACK']) ? 'ROLLBACK' : ''));

		$utable = $upcoming['table'];
		$sharded = $query->shard($upcoming['indexes'][$utable]);
		$upcoming_shards = array_keys($sharded);
		$logServer = Q_Config::get('Db', 'internal', 'sharding', 'logServer', null);

		if ($transaction && $transaction !== 'COMMIT') {
			Q_Utils::sendToNode([
				'Q/method' => 'Db/Shards/log',
				'shards' => $upcoming_shards,
				'sql' => "$transaction;"
			], $logServer);
		}

		Q_Utils::sendToNode([
			'Q/method' => 'Db/Shards/log',
			'shards' => $upcoming_shards,
			'sql' => trim(str_replace("\n", ' ', $sql_template))
		], $logServer);

		if ($transaction === 'COMMIT') {
			Q_Utils::sendToNode([
				'Q/method' => 'Db/Shards/log',
				'shards' => $upcoming_shards,
				'sql' => "$transaction;"
			], $logServer, true);
		}
	}

	protected function execute_handleException($query, $queries, $sql, $exception)
	{
		if (class_exists('Q')) {
			/**
			 * @event Db/query/exception {after}
			 * @param {Db_Query_Mysql} query
			 * @param {array} queries
			 * @param {string} sql
			 * @param {Exception} exception
			 */
			Q::event('Db/query/exception', 
				@compact('query', 'queries', 'sql', 'exception'),
				'after'
			);
		}
		if (!class_exists('Q_Exception_DbQuery')) {
			throw new Exception($exception->getMessage() . " [query was: $sql]", -1);
		}
		throw new Q_Exception_DbQuery(array(
			'sql' => $sql,
			'msg' => $exception->getMessage()
		), 'PDOException');
	}


	/**
	 * Analyzes the query's criteria and decides where to execute the query.
	 * Here is sample shards config:
	 * 
	 * **NOTE:** *"fields" shall be an object with keys as fields names and values containing hash definition
	 * 		in the format "type%length" where type is one of 'md5' or 'normalize' and length is hash length
	 * 		hash definition can be empty string or false. In such case 'md5%7' is used*
	 *
	 * **NOTE:** *"partition" can be an array. In such case shards shall be named after partition points*
	 *
	 *
	 *	"Streams": {
	 *		"prefix": "streams_",
	 *		"dsn": "mysql:host=127.0.0.1;dbname=DBNAME",
	 *		"username": "USER",
	 *		"password": "PASSWORD",
	 *		"driver_options": {
	 *			"3": 2
	 *		},
	 *		"shards": {
	 *			"alpha": {
	 *				"prefix": "alpha_",
	 *				"dsn": "mysql:host=127.0.0.1;dbname=SHARDDBNAME",
	 *				"username": "USER",
	 *				"password": "PASSWORD",
	 *				"driver_options": {
	 *					"3": 2
	 *				}
	 *			},
	 *			"betta": {
	 *				"prefix": "betta_",
	 *				"dsn": "mysql:host=127.0.0.1;dbname=SHARDDBNAME",
	 *				"username": "USER",
	 *				"password": "PASSWORD",
	 *				"driver_options": {
	 *					"3": 2
	 *				}
	 *			},
	 *			"gamma": {
	 *				"prefix": "gamma_",
	 *				"dsn": "mysql:host=127.0.0.1;dbname=SHARDDBNAME",
	 *				"username": "USER",
	 *				"password": "PASSWORD",
	 *				"driver_options": {
	 *					"3": 2
	 *				}
	 *			},
	 *			"delta": {
	 *				"prefix": "delta_",
	 *				"dsn": "mysql:host=127.0.0.1;dbname=SHARDDBNAME",
	 *				"username": "USER",
	 *				"password": "PASSWORD",
	 *				"driver_options": {
	 *					"3": 2
	 *				}
	 *			}
	 *		},
	 *		"indexes": {
	 *			"Stream": {
	 *				"fields": {"publisherId": "md5", "name": "normalize"},
	 *				"partition": {
	 *					"0000000.       ": "alpha",
	 *					"0000000.sample_": "betta",
	 *					"4000000.       ": "gamma",
	 *					"4000000.sample_": "delta",
	 *					"8000000.       ": "alpha",
	 *					"8000000.sample_": "betta",
	 *					"c000000.       ": "gamma",
	 *					"c000000.sample_": "delta"
	 *				}
	 *			}
	 *		}
	 *	}
	 *
	 * @method shard
	 * @param {array} [$upcoming=null] Temporary config to use in sharding. Used during shard split process only
	 * @param {array} [$criteria=null] Overrides the sharding criteria for the query. Rarely used unless testing what shards the query would be executed on. 
	 * @return {array} Returns an array of ($shardName => $query) pairs, where $shardName
	 *  can be the name of a shard, '' for just the main shard, or "*" to have the query run on all the shards.
	 */
	function shard($upcoming = null, $criteria = null)
	{
		if (isset($criteria)) {
			$this->criteria = $criteria;
		}
		$index = $this->shardIndex();
		if (!$index) {
			return array("" => $this);
		}
		if (empty($this->criteria)) {
			return array("*" => $this);
		}
		if (empty($index['fields'])) {
			throw new Exception("Db_Query: index for {$this->className} should have at least one field");
		}
		if (!isset($index['partition'])) {
			return array("" => $this);
		}
		$hashed = array();
		$fields = array_keys($index['fields']);
		foreach ($fields as $i => $field) {
			if (!isset($this->criteria[$field])) {
				// not enough information to target the query
				return array("*" => $this);
			}
			$value = $this->criteria[$field];
			$hash = !empty($index['fields'][$field]) ? $index['fields'][$field] : 'md5';
			$parts = explode('%', $hash);
			$hash = $parts[0];
			$len = isset($parts[1]) ? $parts[1] : self::HASH_LEN;
			if (is_array($value)) {
				$arr = array();
				foreach ($value as $v) {
					$arr[] = static::applyHash($v, $hash, $len);
				}
				$hashed[$i] = $arr;
			} else if ($value instanceof Db_Range) {
				if ($hash !== 'normalize') {
					throw new Exception("Db_Query: ranges don't work with $hash hash");
				}
				$hashed_min = static::applyHash($value->min, $hash, $len);
				$hashed_max = static::applyHash($value->max, $hash, $len);
				$hashed[$i] = new Db_Range(
					$hashed_min, $value->includeMin, $value->includeMax, $hashed_max
				);
			} else {
				$hashed[$i] = static::applyHash($value, $hash, $len);
			}
		}
		if (array_keys($index['partition']) === range(0, count($index['partition']) - 1)) {
			// $index['partition'] is simple array, name the shards after the partition points
			self::$mapping = array_combine($index['partition'], $index['partition']);
		} else {
			self::$mapping = $index['partition'];
		}
		return $this->shard_internal($index, $hashed);
	}

	/**
	 * Re-use an existing (prepared) statement. Rarely used except internally.
	 * @method reuseStatement
	 * @param {Db_Query} $query
	 */
	function reuseStatement($query)
	{
		$this->statement = $query->statement;
		return $this;
	}

	/**
	 * Calculates criteria
	 * @method criteria_internal
	 * @protected
	 * @param {Db_Expression|array|string} $criteria
	 * @param {array} [&$fillCriteria=null]
	 * @return {string}
	 */
	protected function criteria_internal($criteria, &$fillCriteria = null)
	{
		static $i = 1;
		if (!isset($fillCriteria)) {
			$fillCriteria = $this->criteria;
		}

		if (is_array($criteria)) {
			$criteria_list = array();
			foreach ($criteria as $expr => $value) {
				$criteria_list[] = $this->criteria_internal_handleExpression($expr, $value, $fillCriteria, $i);
			}
			return implode(' AND ', $criteria_list);
		}

		if ($criteria instanceof Db_Expression) {
			if (is_array($criteria->parameters)) {
				$this->parameters = array_merge($this->parameters, $criteria->parameters);
			}
			return (string) $criteria;
		}

		return $criteria;
	}

	protected function criteria_internal_handleExpression($expr, $value, &$fillCriteria, &$i)
	{
		$parts = array_map('trim', explode(',', $expr));
		$c = count($parts);

		if ($c > 1) {
			return $this->criteria_internal_tuple($parts, $value, $fillCriteria, $i);
		}

		if ($value === null || $value === Db_Values::$IS_NULL) {
			return static::column($expr) . " IS NULL";
		}

		if ($value === Db_Values::$NOT_NULL) {
			return static::column($expr) . " IS NOT NULL";
		}

		if ($value instanceof Db_Expression) {
			return $this->criteria_internal_expression($expr, $value);
		}

		if (is_array($value)) {
			return $this->criteria_internal_array($expr, $value, $fillCriteria, $i);
		}

		if ($value instanceof Db_Range) {
			return $this->criteria_internal_range($expr, $value, $i);
		}

		return $this->criteria_internal_scalar($expr, $value, $fillCriteria, $i);
	}

	protected function criteria_internal_tuple($columns, $value, &$fillCriteria, &$i)
	{
		$c = count($columns);
		if (!is_array($value)) {
			throw new Exception("Db_Query: The value should be an array of arrays");
		}

		$columnSql = array();
		foreach ($columns as $column) {
			$columnSql[] = static::column($column);
			if (!empty($fillCriteria[$column])) {
				$fillCriteria[$column] = array();
			}
		}

		$list = array();
		foreach ($value as $arr) {
			if (!is_array($arr)) {
				throw new Exception("Db.Query.Mysql: Value ".json_encode($arr)." needs to be an array");
			}
			if (count($arr) !== $c) {
				throw new Exception("Db_Query: Arrays should have $c elements to match tuple expression");
			}
			$vector = array();
			foreach ($arr as $j => $v) {
				$param = ":_where_$i";
				$this->parameters["_where_$i"] = $v;
				$vector[] = $param;
				$fillCriteria[$columns[$j]][] = $v;
				++$i;
			}
			$list[] = '(' . implode(',', $vector) . ')';
		}

		if (empty($list)) {
			return "FALSE";
		}

		return '(' . implode(',', $columnSql) . ') IN (' . implode(',', $list) . ')';
	}

	protected function criteria_internal_expression($expr, Db_Expression $value)
	{
		if (is_array($value->parameters)) {
			$this->parameters = array_merge($this->parameters, $value->parameters);
		}
		$lastChar = substr($expr, -1);
		if ($lastChar === '~') {
			$expr = substr($expr, 0, -1) . ' REGEXP BINARY ';
		}
		return preg_match('/\W/', $lastChar)
			? "$expr ($value)"
			: static::column($expr) . " = ($value)";
	}

	protected function criteria_internal_array($expr, array $value, &$fillCriteria, &$i)
	{
		if (empty($value)) {
			return preg_match('/\W/', substr($expr, -1)) ? "$expr ()" : "FALSE";
		}

		$value = array_unique($value);
		$placeholders = array();
		foreach ($value as $v) {
			$param = ":_where_$i";
			$this->parameters["_where_$i"] = $v;
			$placeholders[] = $param;
			$fillCriteria[$expr][] = $v;
			++$i;
		}

		$value_list = implode(',', $placeholders);
		if (preg_match('/\W/', substr($expr, -1))) {
			return "$expr ($value_list)";
		}
		return static::column($expr) . " IN ($value_list)";
	}

	protected function criteria_internal_scalar($expr, $value, &$fillCriteria, &$i)
	{
		$eq = preg_match('/\W/', substr($expr, -1)) ? '' : ' = ';
		$param = ":_where_$i";
		$this->parameters["_where_$i"] = $value;
		$fillCriteria[$expr] = $value;
		++$i;
		return static::column($expr) . "$eq$param";
	}

	protected function criteria_internal_range($expr, Db_Range $value, &$i)
	{
		$ranges = array_merge([$value], $value->additionalRanges);
		$rangeCriteria = array();

		foreach ($ranges as $range) {
			$conditions = array();
			if (isset($range->min)) {
				$cmp = $range->includeMin ? '>=' : '>';
				$param = ":_where_$i";
				$this->parameters["_where_$i"] = $range->min;
				$conditions[] = static::column($expr) . " $cmp $param";
				++$i;
			}
			if (isset($range->max)) {
				$cmp = $range->includeMax ? '<=' : '<';
				$param = ":_where_$i";
				$this->parameters["_where_$i"] = $range->max;
				$conditions[] = static::column($expr) . " $cmp $param";
				++$i;
			}
			if ($conditions) {
				// if both min and max: "(col >= ? AND col <= ?)"
				// if only one: "col >= ?" or "col <= ?"
				$rangeCriteria[] = count($conditions) > 1
					? '(' . implode(' AND ', $conditions) . ')'
					: $conditions[0];
			}
		}

		if (count($rangeCriteria) > 1) {
			// multiple ranges combined with OR
			return '(' . implode(' OR ', $rangeCriteria) . ')';
		} elseif (count($rangeCriteria) === 1) {
			// just one condition, return directly
			return $rangeCriteria[0];
		} else {
			// no conditions at all
			return '1=1';
		}
	}


	/**
	 * Hydrate an array of associative-array rows into Db_Row objects.
	 * Called from Db_Result::fetchDbRows and fetchDbRow.
	 * @method hydrateDbRows
	 * @static
	 * @param {array} $arrs Array of associative arrays (from PDO fetchAll)
	 * @param {Db_Result|Db_Query_Interface} $result The result or query for init()
	 * @param {string} [$class_name=null] Row class name (must extend Db_Row)
	 * @param {string} [$fields_prefix=''] Prefix to strip from field names
	 * @param {string|array} [$by_field=null] Field name to index results by.
	 *  Pass an array with one element to accumulate arrays of rows per field value.
	 * @param {boolean} [$afterFetch=true] Whether to call afterFetch on each row
	 * @return {array} Array of Db_Row objects (or subclass)
	 */
	static function hydrateDbRows(
		$arrs,
		$result,
		$class_name = null,
		$fields_prefix = '',
		$by_field = null,
		$afterFetch = true)
	{
		if (empty($fields_prefix)) {
			$fields_prefix = '';
		}
		if (empty($class_name)) {
			$class_name = 'Db_Row';
		}
		if ($class_name != 'Db_Row') {
			$parent_classes = class_parents($class_name);
			if (!in_array('Db_Row', $parent_classes)) {
				throw new Exception("Class $class_name does not extend Db_Row");
			}
		}

		$rows = array();
		foreach ($arrs as $arr) {
			$method = array($class_name, 'newRow');
			if (is_callable($method)) {
				$row = call_user_func($method, $arr, $fields_prefix);
			} else {
				$row = new $class_name(array(), false);
				$row->copyFrom($arr, $fields_prefix, false, false);
			}
			$row->init($result);
			$wasSetByField = false;
			if ($by_field) {
				if (is_string($by_field) and isset($row->$by_field)) {
					$rows[$row->$by_field] = $row;
					$wasSetByField = true;
				} else if (is_array($by_field)) {
					$byField = reset($by_field);
					if (isset($row->$byField)) {
						$rows[$row->$byField][] = $row;
						$wasSetByField = true;
					}
				}
			}
			if (!$wasSetByField) {
				$rows[] = $row;
			}
			if ($afterFetch) {
				$callback = array($row, "afterFetch");
				if (is_callable($callback)) {
					$row->afterFetch($result);
				}
			}
		}

		return $rows;
	}

	/**
	 * Returns an array of field names that are "magic" when used
	 * @return {array}
	 */
	static function magicFieldNames()
	{
		return array('insertedTime', 'updatedTime', 'created_time', 'updated_time');
	}

	/**
	 * Calculate hash of the value
	 * @method hashed
	 * @param {string} $value
	 * @param {string} [$hash=null] Hash is one of 'md5' or 'normalize' optionally followed by '%' and number
	 * @return {string}
	 */
	static function hashed($value, $hash = null)
	{
		$hash = !isset($hash) ? $hash : 'md5';
		$parts = explode('%', $hash);
		$hash = $parts[0];
		$len = isset($parts[1]) ? $parts[1] : self::HASH_LEN;
		return static::applyHash($value, $hash, $len);
	}

	/**
	 * Calculates hash of the value
	 * @method applyHash
	 * @protected
	 * @param {string} $value
	 * @param {string} [$hash='normalize']
	 * @param {integer} [$len=self::HASH_LEN]
	 * @return {string}
	 */
	protected static function applyHash($value, $hash = 'normalize', $len = self::HASH_LEN)
	{
		if (!isset($value)) {
			return $value;
		}
		switch ($hash) {
			case 'normalize':
				$hashed = substr(Db::normalize($value), 0, $len);
				break;
			case 'md5':
				$hashed = substr(md5($value), 0, $len);
				break;
			default:
				throw new Exception("Db_Query: The hash $hash is not supported");
		}
		// each hash shall have fixed lenngth. Space is less than any char used in hash so
		// let's pad the result to desired length with spaces
		return str_pad($hashed, $len, " ", STR_PAD_LEFT);
	}

	/**
	 * This method returns the shard index that is used, if any.
	 */
	function shardIndex()
	{
		if (isset($this->cachedShardIndex)) {
			return $this->cachedShardIndex;
		}
		if (!class_exists('Q') || !$this->className) {
			return null;
		}
		$conn_name = $this->db->connectionName();
		$class_name = substr($this->className, strlen($conn_name)+1);
		$info = Q_Config::get('Db', 'upcoming', $conn_name, false);
		if (!$info) {
			$info = Q_Config::get('Db', 'connections', $conn_name, array());
		}
		return $this->cachedShardIndex = isset($info['indexes'][$class_name])
			? $info['indexes'][$class_name]
			: null;
	}

	/**
	 * does a depth first search
	 * and returns the array of shardname => $query pairs
	 * corresponding to which shards are affected
	 * @method shard_internal
	 * @protected
	 * @param {array} $index
	 * @param {string} $hashed
	 * @return {array}
	 */
	protected function shard_internal($index, $hashed)
	{
		// $index['partition'] shall contain strings "XXXXXX.YYYYYY.ZZZZZZ" where each point has full length of the hash
		$partition = array();
		$last_point = null;
		foreach (array_keys(static::$mapping) as $i => $point) {
			$partition[$i] = explode('.', $point);
			if (isset($last_point) and strcmp($point, $last_point) <= 0) {
				throw new Exception("Db_Query shard_internal: in {$this->className} partition, point $i is not greater than the previous point");
			}
			$last_point = $point;
		}
		$keys = array_map(
			array($this, "map_shard"), 
			static::slice_partitions($partition, 0, $hashed)
		);
		return array_fill_keys($keys, $this);
	}

	/**
	 * Narrows the partition list according to hashes
	 * @method slice_partitions
	 * @protected
	 * @param {array} $partition
	 * @param {integer} $j Currently processed hashed array member
	 * @param {array} $hashed
	 * @param {boolean} [$adjust=false]
	 * @return {array}
	 */
	static protected function slice_partitions($partition, $j, $hashed, $adjust = false) {
		// if hashed[$field] is a string only one point shall be found
		// if hashed[$field] is an array, let's process each array member
		// if hashed[$field] is range return all shards from interval min-max
		// do this recursively for each field one by one

		if (count($partition) <= 1) return $partition;

		// this shall be set!
		$hj = $hashed[$j];

		if (is_array($hj)) {
			$result = array();
			$temp = $hashed;
			foreach ($hj as $h) {
				$temp[$j] = $h;
				$result = array_merge(
					$result, 
					static::slice_partitions($partition, $j, $temp, $adjust)
				);
			}
			// $result may contain duplicates!
			return $result;
		}

		// $hj is a string or Db_Range
		$min = $max = $hj;
		$includeMax = true;
		if ($hj instanceof Db_Range) {
			$min = $hj->min;
			$max = $hj->max;
			if (!isset($min)) {
				throw new Exception("Db_Query slice_partitions: The minimum of the range should be set.");
			}
			//$includeMax = $hj->includeMax;
		}
		// the first item to keep
		$lower = 0;
		// the last item to keep
		$upper = count($partition)-1;
		// we need this if adjusting result for range search
		$lower_found = $upper_found = false;

		foreach ($partition as $i => $point) {
			// $upper_found shall be reset in each block
			$upper_found = $upper_found && isset($next);
			$current = $point[$j];
			// if $current is bigger than $max nothing to check anymore.
			// but if we adjust for range, we shall look trough all partition again 
			// to find upper bound at the end of partition array
			if (!$adjust && isset($max) && ($includeMax ? strcmp($current, $max) > 0 : strcmp($current, $max) >= 0)) break;
			// we shall wait till $current and $next are different
			if (($next = isset($partition[$i+1][$j]) ? $partition[$i+1][$j] : null) === $current) continue;
			// when adjusting $next may be less than $current but $lower is already found
			if ($adjust && strcmp($current, $next) > 0) $lower_found = !($next = null);

			// check lower bound we can skip all $partition up to $next but keep $next
			if (!$lower_found && (isset($next) && strcmp($min, $next) >= 0)) $lower = $i+1;

			// now check $next. That's the first time when $max < $next so we've found upper bound
			if (!$upper_found)
				if (!isset($next) || ($includeMax ? strcmp($max, $next) < 0 : strcmp($max, $next) <= 0)) {
					// we have found upper bound. We can skip all partitions starting from the $next
					$upper = $i;
					if (!$adjust) break;
					else $upper_found = true;
				}
		}

		// we are not interested in points up to $lower and over $upper
		// if $hj is Db_Range - check upper bound
		// if we have checked all $hashed - nothing to check anymore,
		// otherwise - check the rest of $hashed
		if (isset($hashed[$j+1])) {
			return static::slice_partitions(
				array_slice($partition, $lower, $upper-$lower+1), 
				$j+1, $hashed, $hj instanceof Db_Range || $adjust
			);
		} else {
			return array_slice($partition, $lower, $upper-$lower+1);
		}
	}

	/**
	 * Check if a field is indexed in a given table.
	 *
	 * This method delegates to an adapter-specific implementation.
	 *
	 * @method isIndexed
	 * @param {string} $table Table name
	 * @param {string} $field Column name
	 * @return {bool}
	 */
	public function isIndexed($table, $field)
	{
		return $this->isIndexed_internal($table, $field);
	}

	/**
	 * Adapter-specific implementation of isIndexed.
	 *
	 * @method isIndexed_internal
	 * @protected
	 * @param {string} $table Table name
	 * @param {string} $field Column name
	 * @return {bool}
	 * @throws {Exception} if not implemented in the subclass
	 */
	protected function isIndexed_internal($table, $field)
	{
		throw new Exception(get_class($this) . " must implement isIndexed_internal");
	}

	/**
	 * Make partition from array of points
	 * @method map_shard
	 * @protected
	 * @param {array} $a
	 * @return {string}
	 */
	static protected function map_shard($a) {
		return self::$mapping[implode('.', $a)];
	}


	protected function renameQueryParameters(Db_Query_Mysql $q)
	{
		static $j = 1;
		$prefix = '_copy_q' . $j . '_';
		$j++;

		if (empty($q->parameters)) {
			return;
		}

		$replacements = array();
		$newParams = array();

		foreach ($q->parameters as $key => $value) {
			if (!is_string($key)) {
				$newParams[$key] = $value;
				continue;
			}

			$newKey = $prefix . $key;
			$replacements[":$key"] = ":$newKey";
			$newParams[$newKey] = $value;
		}

		$q->parameters = $newParams;

		// Rewrite all SQL-bearing strings
		foreach ($q->clauses as $k => $v) {
			if (is_string($v)) {
				$q->clauses[$k] = strtr($v, $replacements);
			}
		}

		foreach ($q->after as $k => $v) {
			if (is_string($v)) {
				$q->after[$k] = strtr($v, $replacements);
			}
		}

		// Rewrite criteria arrays (values may be strings or expressions)
		$q->criteria = $this->rewriteCriteria($q->criteria, $replacements);
	}

	protected function rewriteCriteria($criteria, array $replacements)
	{
		if (is_string($criteria)) {
			return strtr($criteria, $replacements);
		}

		if ($criteria instanceof Db_Expression) {
			return $criteria->copy(); // expression handles itself
		}

		if (is_array($criteria)) {
			$out = array();
			foreach ($criteria as $k => $v) {
				$out[$k] = $this->rewriteCriteria($v, $replacements);
			}
			return $out;
		}

		return $criteria;
	}

	protected function copyClause($clause, Db_Query_Mysql $target)
	{
		if ($clause instanceof Db_Expression) {
			$expr = $clause->copy();
			if (is_array($expr->parameters)) {
				$target->parameters = array_merge(
					$target->parameters,
					$expr->parameters
				);
			}
			return (string)$expr;
		}

		if (is_array($clause)) {
			$out = array();
			foreach ($clause as $k => $v) {
				$out[$k] = $this->copyClause($v, $target);
			}
			return $out;
		}

		return $clause;
	}

	/**
	 * Signals an event if the query appears to not use any suitable index
	 * @method signalMissingIndex
	 * @param {string} $sql
	 * @param {string|null} $shardName
	 */
	protected function signalMissingIndex($sql, $shardName = null)
	{
		if (!class_exists('Q')) {
			return;
		}

		$class = isset($this->className) ? $this->className : null;
		if (!$class || !is_callable([$class, 'indexes'])) {
			return;
		}

		// Only meaningful for read/write queries
		if ($this->type !== Db_Query::TYPE_SELECT
		&& $this->type !== Db_Query::TYPE_UPDATE
		&& $this->type !== Db_Query::TYPE_DELETE) {
			return;
		}

		// You already track intent in the query object
		if (!method_exists($this, 'indexedColumns')) {
			return;
		}

		$columns = $this->indexedColumns();
		if (!$columns) {
			return;
		}

		if ($class::hasIndexOn($columns)) {
			return;
		}

		/**
		 * @event Db/query/missingIndex {after}
		 * @param {Db_Query_Mysql} query
		 * @param {string} class
		 * @param {array} columns
		 * @param {array} indexes
		 * @param {string} sql
		 * @param {string|null} shardName
		 */
		Q::event(
			'Db/query/missingIndex',
			array(
				'query' => $this,
				'class' => $class,
				'columns' => $columns,
				'indexes' => $class::indexes(),
				'sql' => $sql,
				'shardName' => $shardName
			),
			'after'
		);
	}

	/**
	 * Actual points mapping depending if partition is plain or associative array
	 * @property $mapping
	 * @type array
	 * @protected
	 */
	static protected $mapping = null;
	/**
	 * Class cache
	 * @property $cache
	 * @type array
	 */
	static $cache = array();

	/**
	 * If this query writes, drop cached reads of the tables it affects.
	 * @method cacheClearForWrite
	 * @protected
	 * @return {integer} how many cache entries were removed
	 */
	protected function cacheClearForWrite()
	{
		switch ($this->type) {
			case Db_Query::TYPE_INSERT:
			case Db_Query::TYPE_UPDATE:
			case Db_Query::TYPE_DELETE:
				break;
			case Db_Query::TYPE_RAW:
				// only raw statements that actually modify something
				$sql = isset($this->clauses['RAW']) ? $this->clauses['RAW'] : '';
				if (!preg_match('/^\s*(INSERT|UPDATE|DELETE|REPLACE|TRUNCATE|ALTER|DROP|CREATE)\b/i', $sql)) {
					return 0;
				}
				break;
			default:
				return 0;
		}
		$conn = $this->db ? $this->db->connectionName() : null;
		if (!isset($conn) or !isset(self::$cache[$conn])) {
			return 0;
		}
		$tables = $this->tablesAffected();
		return $tables
			? self::cacheClear($conn, $tables)
			: self::cacheClear($conn);   // unknown target: clear the connection
	}

	/**
	 * Best-effort list of tables this query writes to, used to scope cache
	 * invalidation. Returns an empty array when it cannot tell, and the caller
	 * then clears the whole connection rather than risk a stale read.
	 * @method tablesAffected
	 * @return {array}
	 */
	function tablesAffected()
	{
		$tables = array();
		foreach (array('INTO', 'UPDATE', 'FROM') as $clause) {
			if (empty($this->clauses[$clause])) {
				continue;
			}
			$c = $this->clauses[$clause];
			if (is_array($c)) {
				$c = implode(' ', $c);
			}
			foreach (preg_split('/\s*,\s*/', (string)$c) as $piece) {
				$piece = trim($piece);
				if ($piece === '') {
					continue;
				}
				// strip an alias and any quoting
				$piece = preg_split('/\s+/', $piece);
				$piece = str_replace(array('`', '"'), '', $piece[0]);
				if ($piece !== '') {
					$tables[] = $piece;
				}
			}
		}
		if (!$tables and $this->type === Db_Query::TYPE_RAW) {
			$sql = isset($this->clauses['RAW']) ? $this->clauses['RAW'] : '';
			if (preg_match('/\b(?:INTO|UPDATE|FROM|TABLE)\s+[`"]?([A-Za-z0-9_\.]+)/i', $sql, $m)) {
				$tables[] = $m[1];
			}
		}
		return array_values(array_unique($tables));
	}

	/**
	 * Clears cached query results.
	 *
	 * The cache is keyed by connection name and then by the fully substituted
	 * SQL, and nothing clears it on its own -- so a write followed by a read of
	 * the same rows in one process returns the pre-write data. Call this after
	 * writing, or use Db_Query::cacheClearAll() between units of work.
	 *
	 * @method cacheClear
	 * @static
	 * @param {string} [$connName=null] Limit to one connection. Null clears every connection.
	 * @param {string|array} [$tables=null] Limit to entries whose SQL mentions
	 *  any of these tables. Null clears every entry for the connection.
	 *  Matching is textual on the built SQL, so pass the real table name
	 *  including its prefix.
	 * @return {integer} how many cache entries were removed
	 */
	static function cacheClear($connName = null, $tables = null)
	{
		if (!isset($connName)) {
			$removed = 0;
			foreach (array_keys(self::$cache) as $c) {
				$removed += self::cacheClear($c, $tables);
			}
			return $removed;
		}
		if (!isset(self::$cache[$connName])) {
			return 0;
		}
		if (!isset($tables)) {
			$removed = count(self::$cache[$connName]);
			unset(self::$cache[$connName]);
			return $removed;
		}
		if (!is_array($tables)) {
			$tables = array($tables);
		}
		$removed = 0;
		foreach (array_keys(self::$cache[$connName]) as $sql) {
			foreach ($tables as $table) {
				if ($table !== '' and strpos($sql, $table) !== false) {
					unset(self::$cache[$connName][$sql]);
					++$removed;
					break;
				}
			}
		}
		if (empty(self::$cache[$connName])) {
			unset(self::$cache[$connName]);
		}
		return $removed;
	}

	/**
	 * Empties the entire query result cache, for every connection.
	 * @method cacheClearAll
	 * @static
	 * @return {integer} how many connections' caches were dropped
	 */
	static function cacheClearAll()
	{
		$n = count(self::$cache);
		self::$cache = array();
		return $n;
	}
	
	public $cachedShardIndex = null;

	public $lastChunkValue = null;


	/**
	 * Renders a Db_Vector as a literal this engine accepts as a column value.
	 * Adapters override.
	 * @method vectorLiteral
	 * @param {Db_Vector} $vector
	 * @return {mixed}
	 */
	function vectorLiteral(Db_Vector $vector)
	{
		return $vector->toText();
	}

	/**
	 * Converts any Db_Vector bound as a parameter into the engine's wire form.
	 * Without this, passing a vector as an ordinary column value --
	 * $db->insert($table, array('embedding' => Db::vector($e))) -- hands PDO an
	 * object and the server rejects it as a malformed vector. Vectors have to
	 * work as values, not only inside vectorNearestTo().
	 * @method vectorParametersPrepare
	 * @protected
	 */
	protected function vectorParametersPrepare()
	{
		foreach ($this->parameters as $k => $v) {
			if ($v instanceof Db_Vector) {
				$this->parameters[$k] = $this->vectorLiteral($v);
			}
		}
		return $this;
	}

}