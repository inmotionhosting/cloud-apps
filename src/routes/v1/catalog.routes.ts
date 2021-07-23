import express from 'express';
import { CatalogController } from '../../controllers';

const router = express();
const catalogController = new CatalogController();

router
	.get( /charts.*/, catalogController.list )
	.get( /logo.*/, catalogController.getLogo )
	.get( /assets.*/, catalogController.list );

export default router;

/**
 * @swagger
 * tags:
 *   name: Catalog
 *   description: Get Catalog information.
 */

/**
 * @swagger
 * /auth/register:
 *   post:
 *     summary: Register as user
 *     tags: [Auth]
 *     requestBody:
 *       required: true
 *       content:
 *         application/json:
 *           schema:
 *             type: object
 *             required:
 *               - name
 *               - email
 *               - password
 *             properties:
 *               name:
 *                 type: string
 *               email:
 *                 type: string
 *                 format: email
 *                 description: must be unique
 *               password:
 *                 type: string
 *                 format: password
 *                 minLength: 8
 *                 description: At least one number and one letter
 *             example:
 *               name: fake name
 *               email: fake@example.com
 *               password: password1
 *     responses:
 *       "201":
 *         description: Created
 */
